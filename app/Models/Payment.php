<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\BelongsToOwner;
use App\Models\Concerns\CascadesSoftDelete;
use App\Services\CurrencyConverter;
use App\Services\FinanceMonthService;
use App\Services\PaymentCommissionAllocator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Payment extends Model
{
    use BelongsToOwner, CascadesSoftDelete, SoftDeletes;

    protected $fillable = [
        'store_id',
        'paid_on',
        'amount',
        'currency',
        'amount_usd',
        'method',
        'reference',
        'receipt_path',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'paid_on' => 'date',
            'amount' => 'decimal:2',
            'amount_usd' => 'decimal:2',
            'method' => PaymentMethod::class,
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Payment $payment): void {
            $payment->guardClosedMonths();
            app(PaymentCommissionAllocator::class)->releaseAll($payment);
        });

        static::saving(function (Payment $payment): void {
            $payment->guardClosedMonths();

            if ($payment->amount === null) {
                return;
            }

            $matched = $payment->exists
                ? app(PaymentCommissionAllocator::class)->usdMatchingAmount($payment)
                : null;

            $payment->amount_usd = $matched ?? app(CurrencyConverter::class)
                ->toUsd((float) $payment->amount, $payment->currency ?? 'USD');
        });

        static::saved(function (Payment $payment): void {
            if ($payment->periods()->doesntExist()) {
                $payment->syncPeriods([]);
            } else {
                $payment->refreshPeriodUsd();
            }

            $store = $payment->store;
            if (! $store) {
                return;
            }

            $latest = $store->payments()->orderByDesc('paid_on')->first();
            $store->forceFill([
                'last_payment_date' => $latest?->paid_on,
            ])->save();
        });
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function periods(): HasMany
    {
        return $this->hasMany(PaymentPeriod::class)->orderBy('period_month');
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(Commission::class);
    }

    public function isMonthClosed(): bool
    {
        $service = app(FinanceMonthService::class);

        foreach ($this->touchedMonths() as $month) {
            if ($service->isClosed($month)) {
                return true;
            }
        }

        return false;
    }

    private function guardClosedMonths(): void
    {
        $service = app(FinanceMonthService::class);

        foreach ($this->touchedMonths() as $month) {
            $service->assertOpen($month, 'paid_on');
        }
    }

    /**
     * @return list<string>
     */
    private function touchedMonths(): array
    {
        $months = [];

        foreach ([$this->paid_on, $this->getOriginal('paid_on')] as $date) {
            if ($date) {
                $months[] = Carbon::parse($date)->format('Y-m');
            }
        }

        if ($this->exists) {
            foreach ($this->periods()->pluck('period_month') as $month) {
                if ($month) {
                    $months[] = Carbon::parse($month)->format('Y-m');
                }
            }
        }

        return array_values(array_unique($months));
    }

    /**
     * @param  list<array{period_month?: mixed, amount?: mixed}>  $rows
     */
    public function syncPeriods(array $rows): void
    {
        $normalized = collect($rows)
            ->map(function (array $row): ?array {
                if (blank($row['period_month'] ?? null)) {
                    return null;
                }

                return [
                    'period_month' => Carbon::parse($row['period_month'])->startOfMonth()->toDateString(),
                    'amount' => $row['amount'] ?? null,
                ];
            })
            ->filter()
            ->unique('period_month')
            ->values();

        if ($normalized->isEmpty()) {
            $normalized = collect([[
                'period_month' => ($this->paid_on ?? now())->copy()->startOfMonth()->toDateString(),
                'amount' => $this->amount,
            ]]);
        }

        $assigned = $normalized
            ->reject(fn (array $row): bool => $row['amount'] === null || $row['amount'] === '')
            ->sum(fn (array $row): float => (float) $row['amount']);
        $leftover = round((float) $this->amount - $assigned, 2);
        $emptyFilled = false;

        $normalized = $normalized
            ->map(function (array $row) use ($leftover, &$emptyFilled): array {
                if ($row['amount'] !== null && $row['amount'] !== '') {
                    return $row;
                }

                $row['amount'] = $emptyFilled ? 0 : max($leftover, 0);
                $emptyFilled = true;

                return $row;
            })
            ->filter(fn (array $row): bool => (float) $row['amount'] > 0)
            ->values();

        if ($normalized->isEmpty()) {
            $normalized = collect([[
                'period_month' => ($this->paid_on ?? now())->copy()->startOfMonth()->toDateString(),
                'amount' => $this->amount,
            ]]);
        }

        $keepIds = [];

        foreach ($normalized as $row) {
            $month = $row['period_month'];
            $period = $this->periods()->withTrashed()->whereDate('period_month', $month)->first()
                ?? $this->periods()->make(['period_month' => $month]);

            if ($period->trashed()) {
                $period->restore();
            }
            $period->amount = $row['amount'];
            $period->save();
            $keepIds[] = $period->getKey();
        }

        $this->periods()->whereNotIn('id', $keepIds)->delete();
    }

    public function refreshPeriodUsd(): void
    {
        $allocator = app(PaymentCommissionAllocator::class);

        $this->periods()->get()->each(function (PaymentPeriod $period) use ($allocator): void {
            $period->setRelation('payment', $this);
            $matched = $allocator->usdMatchingPeriod($period);
            $period->amount_usd = $matched ?? app(CurrencyConverter::class)
                ->toUsd((float) $period->amount, $this->currency ?? 'USD');
            $period->saveQuietly();
        });
    }
}
