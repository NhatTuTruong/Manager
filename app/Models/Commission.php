<?php

namespace App\Models;

use App\Enums\CommissionStatus;
use App\Models\Concerns\BelongsToOwner;
use App\Services\CurrencyConverter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Commission extends Model
{
    use BelongsToOwner;

    protected $fillable = [
        'store_id',
        'occurred_on',
        'period_month',
        'amount',
        'currency',
        'amount_usd',
        'status',
        'order_reference',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'amount' => 'decimal:2',
            'amount_usd' => 'decimal:2',
            'status' => CommissionStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Commission $commission): void {
            if ($commission->occurred_on && blank($commission->period_month)) {
                $commission->period_month = $commission->occurred_on->format('Y-m');
            }

            if ($commission->amount !== null) {
                $commission->amount_usd = app(CurrencyConverter::class)
                    ->toUsd((float) $commission->amount, $commission->currency ?? 'USD');
            }
        });
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
