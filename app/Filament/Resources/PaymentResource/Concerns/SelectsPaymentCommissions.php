<?php

namespace App\Filament\Resources\PaymentResource\Concerns;

use App\Enums\CommissionStatus;
use App\Models\Commission;
use App\Models\Payment;
use App\Services\PaymentCommissionAllocator;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

trait SelectsPaymentCommissions
{
    /** @var list<int> */
    public array $selectedCommissionIds = [];

    public int $commissionListPage = 1;

    private bool $syncingCommissionAmounts = false;

    public function bootSelectsPaymentCommissions(): void
    {
        $this->hasDatabaseTransactions = true;
    }

    public function afterFill(): void
    {
        if (! method_exists($this, 'getRecord')) {
            return;
        }

        $record = $this->getRecord();

        if (! $record instanceof Payment) {
            return;
        }

        $this->selectedCommissionIds = $record->commissions()
            ->orderBy('id')
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    public function updatedData(mixed $value = null, ?string $key = null): void
    {
        if (! is_string($key) || $this->syncingCommissionAmounts) {
            return;
        }

        if ($key === 'store_id') {
            $this->refreshPaymentCommissionSelection(storeChanged: true);

            return;
        }

        if ($key === 'currency' || $key === 'periods' || str_starts_with($key, 'periods.')) {
            $this->refreshPaymentCommissionSelection();
        }
    }

    public function refreshPaymentCommissionSelection(bool $storeChanged = false): void
    {
        if ($this->syncingCommissionAmounts) {
            return;
        }

        $hadSelection = $this->selectedCommissionIds !== [];
        $this->commissionListPage = 1;

        if ($storeChanged) {
            $this->selectedCommissionIds = [];

            if ($hadSelection) {
                $this->syncPeriodAmountsFromSelectedCommissions(clearWhenEmpty: true);
            }

            return;
        }

        $this->pruneSelectedCommissions();

        if ($hadSelection) {
            $this->syncPeriodAmountsFromSelectedCommissions(clearWhenEmpty: true);
        }
    }

    public function togglePaymentCommission(int $id): void
    {
        $id = (int) $id;
        $selected = array_map(fn (mixed $current): int => (int) $current, $this->selectedCommissionIds);

        if (in_array($id, $selected, true)) {
            $selected = array_values(array_filter(
                $selected,
                fn (int $current): bool => $current !== $id,
            ));
        } else {
            $selected[] = $id;
        }

        $this->selectedCommissionIds = array_values($selected);
        $this->syncPeriodAmountsFromSelectedCommissions(clearWhenEmpty: true);
    }

    public function selectAllPaymentCommissions(): void
    {
        $ids = $this->payableCommissionQuery()
            ->orderBy('id')
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $this->selectedCommissionIds = $ids;

        if ($ids !== []) {
            $this->syncPeriodAmountsFromSelectedCommissions(clearWhenEmpty: true);
        }
    }

    public function clearPaymentCommissions(): void
    {
        if ($this->selectedCommissionIds === []) {
            return;
        }

        $this->selectedCommissionIds = [];
        $this->syncPeriodAmountsFromSelectedCommissions(clearWhenEmpty: true);
    }

    public function setPaymentCommissionPage(int $page): void
    {
        $this->commissionListPage = max(1, $page);
    }

    /**
     * @return array{
     *     ready: bool,
     *     reason: ?string,
     *     commissions: Collection<int, Commission>,
     *     selectedIds: list<int>,
     *     selectedCount: int,
     *     payableCount: int,
     *     selectedTotal: string,
     *     page: int,
     *     lastPage: int
     * }
     */
    public function paymentCommissionPickerViewData(): array
    {
        $currency = (string) ($this->data['currency'] ?? 'USD');
        $selectedIds = array_values(array_map(fn (mixed $id): int => (int) $id, $this->selectedCommissionIds));
        $storeId = (int) ($this->data['store_id'] ?? 0);
        $months = $this->selectedPeriodMonths();

        if ($storeId < 1 || $months === []) {
            return [
                'ready' => false,
                'reason' => $storeId < 1 ? 'store' : 'month',
                'commissions' => collect(),
                'selectedIds' => $selectedIds,
                'selectedCount' => count($selectedIds),
                'payableCount' => 0,
                'selectedTotal' => $this->formatPaymentAmount(0, $currency),
                'page' => 1,
                'lastPage' => 1,
            ];
        }

        $query = $this->payableCommissionQuery()->orderByDesc('occurred_on')->orderByDesc('id');
        $payableCount = (clone $query)->count();
        $perPage = 10;
        $lastPage = max(1, (int) ceil($payableCount / $perPage));
        $page = min(max(1, $this->commissionListPage), $lastPage);

        return [
            'ready' => true,
            'reason' => null,
            'commissions' => (clone $query)->forPage($page, $perPage)->get(),
            'selectedIds' => $selectedIds,
            'selectedCount' => count($selectedIds),
            'payableCount' => $payableCount,
            'selectedTotal' => $this->formatPaymentAmount(
                round((float) array_sum(app(PaymentCommissionAllocator::class)->sumsForIds($selectedIds, $currency)), 2),
                $currency,
            ),
            'page' => $page,
            'lastPage' => $lastPage,
        ];
    }

    protected function attachSelectedCommissions(): void
    {
        $record = $this->getRecord();

        if (! $record instanceof Payment) {
            return;
        }

        try {
            app(PaymentCommissionAllocator::class)->attach(
                $record,
                $this->selectedCommissionIds,
                collect($this->periodRows)->pluck('period_month')->all(),
            );
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first();

            Notification::make()
                ->title('Không thể gắn hoa hồng')
                ->body(is_string($message) ? $message : 'Không thể gắn hoa hồng vào khoản thanh toán.')
                ->danger()
                ->send();

            throw (new Halt)->rollBackDatabaseTransaction();
        }
    }

    /**
     * @return list<string>
     */
    protected function selectedPeriodMonths(): array
    {
        $months = [];

        foreach ($this->data['periods'] ?? [] as $period) {
            if (! is_array($period)) {
                continue;
            }

            $month = PaymentCommissionAllocator::normalizeMonth($period['period_month'] ?? null);

            if ($month !== null) {
                $months[$month] = $month;
            }
        }

        return array_values($months);
    }

    /**
     * @return Builder<Commission>
     */
    protected function payableCommissionQuery(): Builder
    {
        $storeId = (int) ($this->data['store_id'] ?? 0);
        $months = $this->selectedPeriodMonths();
        $paymentId = $this->currentPaymentId();

        if ($storeId < 1 || $months === []) {
            return Commission::query()->whereRaw('0 = 1');
        }

        return Commission::query()
            ->where('store_id', $storeId)
            ->where(function (Builder $query) use ($months): void {
                foreach ($months as $month) {
                    $start = Carbon::parse($month);
                    $query->orWhereBetween('occurred_on', [
                        $start->toDateString(),
                        $start->copy()->endOfMonth()->toDateString(),
                    ]);
                }
            })
            ->where(function (Builder $query) use ($paymentId): void {
                $query->where('status', CommissionStatus::Approved);

                if ($paymentId !== null) {
                    $query->orWhere(function (Builder $query) use ($paymentId): void {
                        $query->where('payment_id', $paymentId)
                            ->where('status', CommissionStatus::Paid);
                    });
                }
            });
    }

    protected function currentPaymentId(): ?int
    {
        if (! method_exists($this, 'getRecord')) {
            return null;
        }

        $record = $this->getRecord();

        return $record instanceof Payment ? (int) $record->getKey() : null;
    }

    protected function pruneSelectedCommissions(): void
    {
        if ($this->selectedCommissionIds === []) {
            return;
        }

        $allowed = $this->payableCommissionQuery()
            ->whereIn('id', $this->selectedCommissionIds)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        if ($this->selectedCommissionIds !== $allowed) {
            $this->selectedCommissionIds = $allowed;
        }
    }

    protected function syncPeriodAmountsFromSelectedCommissions(bool $clearWhenEmpty): void
    {
        if ($this->syncingCommissionAmounts) {
            return;
        }

        $this->syncingCommissionAmounts = true;

        try {
            $selected = array_values(array_unique(array_map(
                fn (mixed $id): int => (int) $id,
                $this->selectedCommissionIds,
            )));
            $allowed = $selected === []
                ? []
                : $this->payableCommissionQuery()
                    ->whereIn('id', $selected)
                    ->orderBy('id')
                    ->pluck('id')
                    ->map(fn (mixed $id): int => (int) $id)
                    ->all();

            if ($this->selectedCommissionIds !== $allowed) {
                $this->selectedCommissionIds = $allowed;
            }

            if ($allowed === [] && ! $clearWhenEmpty) {
                return;
            }

            $currency = (string) ($this->data['currency'] ?? 'USD');
            $sums = app(PaymentCommissionAllocator::class)->sumsForIds($allowed, $currency);
            $periods = $this->data['periods'] ?? [];

            foreach ($periods as $key => $period) {
                if (! is_array($period)) {
                    continue;
                }

                $month = PaymentCommissionAllocator::normalizeMonth($period['period_month'] ?? null);

                if ($month === null) {
                    continue;
                }

                $periods[$key]['amount'] = $allowed === []
                    ? null
                    : number_format($sums[$month] ?? 0, 2, '.', '');
            }

            if (json_encode($periods) !== json_encode($this->data['periods'] ?? [])) {
                $this->data['periods'] = $periods;
            }
        } finally {
            $this->syncingCommissionAmounts = false;
        }
    }

    protected function formatPaymentAmount(float $amount, string $currency): string
    {
        $formatted = number_format($amount, 2);

        return strtoupper($currency) === 'USD' ? '$'.$formatted : $formatted.' '.strtoupper($currency);
    }
}
