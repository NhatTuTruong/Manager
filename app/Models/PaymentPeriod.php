<?php

namespace App\Models;

use App\Services\CurrencyConverter;
use App\Services\FinanceMonthService;
use App\Services\PaymentCommissionAllocator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class PaymentPeriod extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'payment_id',
        'period_month',
        'amount',
        'amount_usd',
    ];

    protected function casts(): array
    {
        return [
            'period_month' => 'date:Y-m-d',
            'amount' => 'decimal:2',
            'amount_usd' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (PaymentPeriod $period): void {
            $period->guardClosedMonths();

            if ($period->period_month !== null) {
                $period->period_month = $period->period_month->copy()->startOfMonth()->toDateString();
            }

            $matched = $period->payment_id
                ? app(PaymentCommissionAllocator::class)->usdMatchingPeriod($period)
                : null;
            $currency = $period->payment?->currency ?? 'USD';
            $period->amount_usd = $matched ?? app(CurrencyConverter::class)
                ->toUsd((float) $period->amount, $currency);
        });

        static::deleting(function (PaymentPeriod $period): void {
            $period->guardClosedMonths();
        });
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function scopeOverlappingRange(Builder $query, ?Carbon $from, ?Carbon $until): Builder
    {
        if ($from) {
            $query->whereDate('period_month', '>=', $from->copy()->startOfMonth());
        }

        if ($until) {
            $query->whereDate('period_month', '<=', $until);
        }

        return $query;
    }

    public function guardClosedMonths(): void
    {
        $service = app(FinanceMonthService::class);
        $service->assertOpen($this->period_month?->format('Y-m'), 'period_month');

        $original = $this->getOriginal('period_month');

        if ($original) {
            $service->assertOpen(Carbon::parse($original)->format('Y-m'), 'period_month');
        }
    }
}
