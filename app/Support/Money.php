<?php

namespace App\Support;

use App\Services\CurrencyConverter;
use Closure;

class Money
{
    /**
     * Format an amount stored in USD in the session's display currency (USD or VNĐ).
     */
    public static function usd(float|int|string|null $amount): string
    {
        $value = DisplayCurrency::fromUsd($amount);

        if (DisplayCurrency::isVnd()) {
            return number_format($value, 0, ',', '.').' ₫';
        }

        return '$'.number_format($value, 2);
    }

    /**
     * Format an amount stored in a source currency in the session's display currency.
     */
    public static function currency(float|int|string|null $amount, ?string $currency = 'USD'): string
    {
        $code = $currency ?? 'USD';
        $amountInUsd = app(CurrencyConverter::class)->toUsdIfRated((float) $amount, $code);

        if ($amountInUsd === null) {
            return number_format((float) $amount, 2).' '.$code;
        }

        return static::usd($amountInUsd);
    }

    /**
     * Formatter for Filament columns and summarizers whose state is in USD.
     */
    public static function formatter(): Closure
    {
        return fn (mixed $state): ?string => blank($state) ? null : static::usd($state);
    }

    /**
     * Formatter for Filament columns whose state is in a record's source currency.
     */
    public static function currencyFormatter(string $currencyField = 'currency'): Closure
    {
        return fn (mixed $state, mixed $record): ?string => blank($state)
            ? null
            : static::currency($state, $record?->{$currencyField});
    }
}
