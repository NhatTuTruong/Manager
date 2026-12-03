<?php

namespace App\Models;

use App\Services\CurrencyConverter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class PaymentPeriod extends Model
{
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
            if ($period->period_month !== null) {
                $period->period_month = $period->period_month->copy()->startOfMonth()->toDateString();
            }

            $currency = $period->payment?->currency ?? 'USD';
            $period->amount_usd = app(CurrencyConverter::class)
                ->toUsd((float) $period->amount, $currency);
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
}
