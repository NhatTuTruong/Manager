<?php

namespace App\Support;

use App\Services\CurrencyConverter;

/**
 * Currency every USD-based amount is shown in across the panel, chosen per session.
 */
class DisplayCurrency
{
    public const SESSION_KEY = 'display_currency';

    public const DEFAULT = 'USD';

    /** @var array<string, string> */
    public const OPTIONS = [
        'USD' => 'USD ($)',
        'VND' => 'VNĐ (₫)',
    ];

    public static function current(): string
    {
        $currency = session(self::SESSION_KEY, self::DEFAULT);

        return is_string($currency) && array_key_exists($currency, self::OPTIONS) ? $currency : self::DEFAULT;
    }

    public static function set(string $currency): void
    {
        session([self::SESSION_KEY => array_key_exists($currency, self::OPTIONS) ? $currency : self::DEFAULT]);
    }

    public static function isVnd(): bool
    {
        return self::current() === 'VND';
    }

    /**
     * Convert an amount stored in USD into the current display currency.
     */
    public static function fromUsd(float|int|string|null $usd): float
    {
        $usd = (float) $usd;

        if (! self::isVnd()) {
            return $usd;
        }

        return round($usd * app(CurrencyConverter::class)->usdVndRate());
    }
}
