<?php

namespace App\Support;

use App\Models\AppSetting;
use App\Services\CurrencyConverter;

/**
 * Currency every USD-based amount is shown in across the panel.
 * A session choice overrides the account default until the session ends.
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

    private static ?string $resolved = null;

    public static function current(): string
    {
        if (self::$resolved !== null) {
            return self::$resolved;
        }

        $currency = session(self::SESSION_KEY);

        if (! is_string($currency) || ! array_key_exists($currency, self::OPTIONS)) {
            $currency = AppSetting::current()->display_currency ?? self::DEFAULT;
        }

        return self::$resolved = (is_string($currency) && array_key_exists($currency, self::OPTIONS))
            ? $currency
            : self::DEFAULT;
    }

    public static function set(string $currency): void
    {
        $currency = array_key_exists($currency, self::OPTIONS) ? $currency : self::DEFAULT;

        session([self::SESSION_KEY => $currency]);
        self::$resolved = $currency;
    }

    public static function flush(): void
    {
        self::$resolved = null;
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
