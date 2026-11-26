<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\BelongsToOwner;
use App\Services\CurrencyConverter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use BelongsToOwner;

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
        static::saving(function (Payment $payment): void {
            if ($payment->amount !== null) {
                $payment->amount_usd = app(CurrencyConverter::class)
                    ->toUsd((float) $payment->amount, $payment->currency ?? 'USD');
            }
        });

        static::saved(function (Payment $payment): void {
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
}
