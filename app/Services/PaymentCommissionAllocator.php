<?php

namespace App\Services;

use App\Enums\CommissionStatus;
use App\Models\Commission;
use App\Models\Payment;
use App\Models\PaymentPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentCommissionAllocator
{
    public function __construct(private CurrencyConverter $converter) {}

    public static function normalizeMonth(mixed $month): ?string
    {
        if (blank($month)) {
            return null;
        }

        try {
            return Carbon::parse((string) $month)->startOfMonth()->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  list<int>  $ids
     * @return array<string, float>
     */
    public function sumsForIds(array $ids, string $currency): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->sumsByMonth(
            Commission::query()->whereIn('id', $ids)->orderBy('id')->get(),
            $currency,
        );
    }

    /**
     * @param  Collection<int, Commission>  $commissions
     * @return array<string, float>
     */
    public function sumsByMonth(Collection $commissions, string $currency): array
    {
        $sums = [];

        foreach ($commissions as $commission) {
            $month = self::normalizeMonth($commission->occurred_on);

            if ($month === null) {
                continue;
            }

            $line = $this->amountInCurrency($commission, $currency);
            $sums[$month] = round(($sums[$month] ?? 0) + $line, 2);
        }

        return $sums;
    }

    /**
     * Link the chosen commissions to this payment and make the stored amounts
     * equal their totals. An empty selection only releases commissions previously
     * linked here, leaving a manually entered amount untouched.
     *
     * @param  list<int>  $ids
     * @param  list<mixed>  $periodMonths
     */
    public function attach(Payment $payment, array $ids, array $periodMonths): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map(fn (mixed $id): int => (int) $id, $ids),
            fn (int $id): bool => $id > 0,
        )));
        $months = array_values(array_unique(array_filter(array_map(
            fn (mixed $month): ?string => self::normalizeMonth($month),
            $periodMonths,
        ))));

        DB::transaction(function () use ($payment, $ids, $months): void {
            $locked = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->first();

            if (! $locked instanceof Payment) {
                throw ValidationException::withMessages([
                    'commission_ids' => 'Khoản thanh toán không còn tồn tại.',
                ]);
            }

            /** @var Collection<int, Commission> $selected */
            $selected = $ids === []
                ? collect()
                : Commission::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();

            if ($selected->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'commission_ids' => 'Một số hoa hồng không còn tồn tại. Hãy chọn lại.',
                ]);
            }

            foreach ($selected as $commission) {
                $this->assertPayable($locked, $commission, $months);
            }

            $this->releaseUnselected($locked, $ids);

            foreach ($selected as $commission) {
                $commission->status = CommissionStatus::Paid;
                $commission->payment_id = $locked->getKey();
                $commission->saveQuietly();
            }

            if ($ids !== []) {
                $this->recalculate($locked);
            } else {
                $locked->amount_usd = $this->converter->toUsd((float) $locked->amount, $locked->currency ?? 'USD');
                $locked->saveQuietly();
                $locked->refreshPeriodUsd();
            }
        });
    }

    public function releaseAll(Payment $payment): void
    {
        $this->releaseUnselected($payment, []);
    }

    public function recalculate(Payment $payment): void
    {
        $commissions = $payment->commissions()->orderBy('occurred_on')->orderBy('id')->get();
        $currency = $payment->currency ?? 'USD';
        $sums = $this->sumsByMonth($commissions, $currency);

        if ($sums === []) {
            $payment->amount = 0;
            $payment->amount_usd = 0;
            $payment->saveQuietly();
            $payment->periods()->delete();

            return;
        }

        $total = round((float) array_sum($sums), 2);
        $payment->amount = $total;
        $payment->amount_usd = $this->recordedUsd($commissions);
        $payment->saveQuietly();
        $payment->syncPeriods(collect($sums)
            ->map(fn (float $amount, string $month): array => [
                'period_month' => $month,
                'amount' => $amount,
            ])
            ->values()
            ->all());
    }

    public function reconcileAfterSave(Commission $commission): void
    {
        $watched = ['amount', 'currency', 'occurred_on', 'status', 'payment_id', 'amount_usd', 'store_id'];

        if (! $commission->wasRecentlyCreated && ! $commission->wasChanged($watched)) {
            return;
        }

        $originalPaymentId = $commission->getOriginal('payment_id');
        $originalPaymentId = $originalPaymentId !== null && $originalPaymentId !== ''
            ? (int) $originalPaymentId
            : null;

        if ($commission->payment_id) {
            $linked = Payment::query()->find($commission->payment_id);

            if ($linked instanceof Payment && (int) $commission->store_id !== (int) $linked->store_id) {
                if ($commission->status === CommissionStatus::Paid) {
                    $commission->status = CommissionStatus::Approved;
                }

                $commission->payment_id = null;
                $commission->saveQuietly();
                $this->recalculate($linked);

                return;
            }
        }

        if ($commission->payment_id && $commission->status !== CommissionStatus::Paid) {
            $commission->payment_id = null;
            $commission->saveQuietly();
        }

        if ($commission->wasRecentlyCreated && $originalPaymentId === null && ! $commission->payment_id) {
            return;
        }

        $currentPaymentId = $commission->payment_id ? (int) $commission->payment_id : null;

        foreach (array_values(array_unique(array_filter([$originalPaymentId, $currentPaymentId]))) as $paymentId) {
            $payment = Payment::query()->find($paymentId);

            if ($payment instanceof Payment) {
                $this->recalculate($payment);
            }
        }
    }

    public function reconcileAfterDelete(Commission $commission): void
    {
        if (! $commission->payment_id) {
            return;
        }

        $payment = Payment::query()->find($commission->payment_id);

        if ($payment instanceof Payment) {
            $this->recalculate($payment);
        }
    }

    /**
     * USD already stored on each commission. A later exchange-rate change must not
     * reprice a payment that settles those commissions.
     *
     * @param  Collection<int, Commission>  $commissions
     */
    public function recordedUsd(Collection $commissions): float
    {
        return round((float) $commissions->sum(function (Commission $commission): float {
            if ($commission->amount_usd !== null && $commission->amount_usd !== '') {
                return (float) $commission->amount_usd;
            }

            return $this->converter->toUsd((float) $commission->amount, $commission->currency ?? 'USD');
        }), 2);
    }

    /**
     * Historical USD when this payment amount is exactly the linked commissions.
     * A hand-edited amount keeps a fresh conversion instead.
     */
    public function usdMatchingAmount(Payment $payment): ?float
    {
        $commissions = $payment->commissions()->get();

        if ($commissions->isEmpty() || $payment->amount === null) {
            return null;
        }

        $expected = round((float) array_sum($this->sumsByMonth($commissions, $payment->currency ?? 'USD')), 2);

        if (abs($expected - (float) $payment->amount) >= 0.01) {
            return null;
        }

        return $this->recordedUsd($commissions);
    }

    public function usdMatchingPeriod(PaymentPeriod $period): ?float
    {
        $payment = $period->payment;

        if (! $payment instanceof Payment || $period->period_month === null || $period->amount === null) {
            return null;
        }

        $start = Carbon::parse($period->period_month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $commissions = $payment->commissions()
            ->whereDate('occurred_on', '>=', $start->toDateString())
            ->whereDate('occurred_on', '<=', $end->toDateString())
            ->get();

        if ($commissions->isEmpty()) {
            return null;
        }

        $expected = round((float) array_sum($this->sumsByMonth($commissions, $payment->currency ?? 'USD')), 2);

        if (abs($expected - (float) $period->amount) >= 0.01) {
            return null;
        }

        return $this->recordedUsd($commissions);
    }

    /**
     * Native amount when the currencies match. Otherwise convert the USD stored
     * on the commission, so a rate change does not rewrite an old commission.
     */
    public function amountInCurrency(Commission $commission, string $currency): float
    {
        $currency = strtoupper($currency);
        $source = strtoupper((string) ($commission->currency ?: 'USD'));

        if ($source === $currency) {
            return round((float) $commission->amount, 2);
        }

        $usd = ($commission->amount_usd !== null && $commission->amount_usd !== '')
            ? (float) $commission->amount_usd
            : $this->converter->toUsd((float) $commission->amount, $source);

        if ($currency === 'USD') {
            return round($usd, 2);
        }

        return $this->converter->convert($usd, 'USD', $currency);
    }

    /**
     * @param  list<string>  $months
     */
    private function assertPayable(Payment $payment, Commission $commission, array $months): void
    {
        $label = $this->label($commission);

        if ((int) $commission->store_id !== (int) $payment->store_id) {
            throw ValidationException::withMessages([
                'commission_ids' => $label.' không thuộc store của khoản thanh toán.',
            ]);
        }

        $month = self::normalizeMonth($commission->occurred_on);

        if ($month === null || ! in_array($month, $months, true)) {
            throw ValidationException::withMessages([
                'commission_ids' => $label.' không nằm trong các tháng đang thanh toán.',
            ]);
        }

        $linkedHere = (int) $commission->payment_id === (int) $payment->getKey();
        $payable = $commission->status === CommissionStatus::Approved
            || ($linkedHere && $commission->status === CommissionStatus::Paid);

        if (! $payable || ($commission->payment_id && ! $linkedHere)) {
            throw ValidationException::withMessages([
                'commission_ids' => $label.' đã được thanh toán hoặc không còn ở trạng thái Đã duyệt.',
            ]);
        }
    }

    /**
     * @param  list<int>  $keepIds
     */
    private function releaseUnselected(Payment $payment, array $keepIds): void
    {
        $query = Commission::query()
            ->where('payment_id', $payment->getKey())
            ->orderBy('id')
            ->lockForUpdate();

        if ($keepIds !== []) {
            $query->whereNotIn('id', $keepIds);
        }

        $query->get()->each(function (Commission $commission): void {
            if ($commission->status === CommissionStatus::Paid) {
                $commission->status = CommissionStatus::Approved;
            }

            $commission->payment_id = null;
            $commission->saveQuietly();
        });
    }

    private function label(Commission $commission): string
    {
        $codes = Commission::normalizeOrderReferences($commission->order_reference);

        return 'Hoa hồng '.($codes[0] ?? '#'.$commission->getKey());
    }
}
