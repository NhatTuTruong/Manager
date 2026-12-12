<?php

namespace App\Services;

use App\Models\User;
use Closure;
use DateTimeInterface;
use DomainException;
use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceMonthService
{
    public const LOCKED_MESSAGE = 'Tháng đã chốt. Hãy nhờ quản trị viên mở lại trước khi thêm, sửa hoặc xóa.';

    public const IMPORT_BLOCKED_NOTE = 'File có dữ liệu thuộc tháng đã chốt nên không nhập dòng nào.';

    /** @var list<string>|null */
    private ?array $closedMonths = null;

    public function close(string $month): void
    {
        $this->ensureAdmin();
        $this->ensurePastMonth($month);

        DB::transaction(function () use ($month): void {
            $row = DB::table('finance_month_closures')->where('month', $month)->lockForUpdate()->first();

            if ($row !== null && $row->closed_at !== null) {
                throw new DomainException('Tháng này đã được chốt.');
            }

            $now = now();
            $values = [
                'closed_at' => $now,
                'closed_by' => Auth::id(),
                'updated_at' => $now,
            ];

            if ($row === null) {
                DB::table('finance_month_closures')->insert([
                    'month' => $month,
                    'created_at' => $now,
                    ...$values,
                ]);
            } else {
                DB::table('finance_month_closures')->where('month', $month)->update($values);
            }
        });

        $this->closedMonths = null;
    }

    public function reopen(string $month): void
    {
        $this->ensureAdmin();

        $updated = DB::table('finance_month_closures')
            ->where('month', $month)
            ->whereNotNull('closed_at')
            ->update([
                'closed_at' => null,
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            throw new DomainException('Tháng này chưa được chốt.');
        }

        $this->closedMonths = null;
    }

    public function isClosed(string $month): bool
    {
        return in_array($month, $this->closedMonthList(), true);
    }

    /**
     * @return list<string>
     */
    public function closedMonthList(): array
    {
        return $this->closedMonths ??= DB::table('finance_month_closures')
            ->whereNotNull('closed_at')
            ->orderBy('month')
            ->pluck('month')
            ->all();
    }

    /**
     * @return array{rows: list<array{month: string, month_label: string, closed_at_label: string, closed_by_name: string}>, page: int, last_page: int, total: int}
     */
    public function closurePage(int $page, int $perPage = 10): array
    {
        $perPage = max(1, $perPage);
        $total = DB::table('finance_month_closures')->whereNotNull('closed_at')->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $lastPage);

        $rows = DB::table('finance_month_closures as closures')
            ->leftJoin('users', 'users.id', '=', 'closures.closed_by')
            ->whereNotNull('closures.closed_at')
            ->orderByDesc('closures.month')
            ->forPage($page, $perPage)
            ->get(['closures.month', 'closures.closed_at', 'users.name as closed_by_name'])
            ->map(fn (object $row): array => [
                'month' => (string) $row->month,
                'month_label' => Carbon::createFromFormat('!Y-m', (string) $row->month)->format('m/Y'),
                'closed_at_label' => Carbon::parse($row->closed_at)->format('d/m/Y H:i'),
                'closed_by_name' => filled($row->closed_by_name) ? (string) $row->closed_by_name : '—',
            ])
            ->all();

        return [
            'rows' => $rows,
            'page' => $page,
            'last_page' => $total === 0 ? 1 : $lastPage,
            'total' => $total,
        ];
    }

    public function assertOpen(?string $month, string $field = 'month'): void
    {
        if ($month !== null && $this->isClosed(substr($month, 0, 7))) {
            throw ValidationException::withMessages([$field => self::LOCKED_MESSAGE]);
        }
    }

    /**
     * Reject a form date before the record is saved, and show the lock alert once.
     *
     * @param  (Closure(string): bool)|null  $alsoClosed
     */
    public function closedMonthRule(?Closure $alsoClosed = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($alsoClosed): void {
            $month = $this->monthKey($value);

            if ($month === null) {
                return;
            }

            $locked = $this->isClosed($month) || ($alsoClosed !== null && $alsoClosed($month));

            if (! $locked) {
                return;
            }

            if (! app()->bound('finance-month-lock-notified')) {
                app()->instance('finance-month-lock-notified', true);

                Notification::make()
                    ->title('Tháng đã chốt')
                    ->body(self::LOCKED_MESSAGE)
                    ->danger()
                    ->send();
            }

            $fail(self::LOCKED_MESSAGE);
        };
    }

    /**
     * @param  list<string|null>  $months
     */
    public function firstClosed(array $months): ?string
    {
        foreach ($months as $month) {
            $key = $this->monthKey($month);

            if ($key !== null && $this->isClosed($key)) {
                return $key;
            }
        }

        return null;
    }

    public function importClosedMessage(string $month): string
    {
        $label = Carbon::createFromFormat('!Y-m', $month)->format('m/Y');

        return "Tháng {$label} đã chốt. Hãy nhờ quản trị viên mở lại trước khi nhập.";
    }

    /**
     * @param  list<array{line: int, message: string}>  $errors
     * @return array{imported: int, skipped: int, errors: list<array{line: int, message: string}>, rows: int, valid: int, invalid: int, duplicates: int, blocked: true, note: string}
     */
    public function blockedImportResult(int $rows, array $errors): array
    {
        return [
            'imported' => 0,
            'skipped' => $rows,
            'errors' => $errors,
            'rows' => $rows,
            'valid' => 0,
            'invalid' => count($errors),
            'duplicates' => 0,
            'blocked' => true,
            'note' => self::IMPORT_BLOCKED_NOTE,
        ];
    }

    public function monthKey(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m');
        }

        if (! is_scalar($value)) {
            return null;
        }

        $value = (string) $value;

        if (preg_match('/^(\d{4}-\d{2})/', $value, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    private function ensureAdmin(): void
    {
        $user = Auth::user();

        if (! $user instanceof User || ! $user->isAdmin()) {
            throw new DomainException('Chỉ quản trị viên mới được chốt hoặc mở tháng.');
        }
    }

    private function ensurePastMonth(string $month): void
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $month) || $month >= now()->format('Y-m')) {
            throw new DomainException('Chỉ có thể chốt tháng đã kết thúc.');
        }
    }
}
