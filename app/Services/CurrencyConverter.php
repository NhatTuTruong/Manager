<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Currency;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Cache;

class CurrencyConverter
{
    public const USD_RATES_CACHE_KEY = 'currency_usd_rates';

    private ?float $usdVndRate = null;

    public function toUsd(float $amount, string $code = 'USD'): float
    {
        $code = strtoupper($code);

        if ($code === 'USD') {
            return round($amount, 2);
        }

        $rate = $this->rate($code);

        return round($amount * $rate, 2);
    }

    public function hasRate(string $code): bool
    {
        return $this->configuredUsdRate($code) !== null;
    }

    /**
     * Convert to USD, or return null when this account has no rate for the code.
     */
    public function toUsdIfRated(float $amount, string $code = 'USD'): ?float
    {
        $rate = $this->configuredUsdRate($code);

        if ($rate === null) {
            return null;
        }

        return round($amount * $rate, 2);
    }

    public function convert(float $amount, string $from, string $to): float
    {
        $from = strtoupper($from);
        $to = strtoupper($to);

        if ($from === $to) {
            return round($amount, 2);
        }

        $usd = $this->toUsd($amount, $from);

        if ($to === 'USD') {
            return $usd;
        }

        $rate = $this->rate($to);

        if ($rate <= 0) {
            return $usd;
        }

        return round($usd / $rate, 2);
    }

    /**
     * Value of one unit of the given currency in USD.
     */
    public function rate(string $code): float
    {
        return $this->configuredUsdRate($code) ?? 1.0;
    }

    /**
     * USD value of one unit, or null when the code has no configured rate.
     */
    private function configuredUsdRate(string $code): ?float
    {
        $code = strtoupper($code);

        if ($code === 'USD') {
            return 1.0;
        }

        if ($code === 'VND') {
            return 1 / $this->usdVndRate();
        }

        $rates = Cache::remember(self::ratesCacheKey(), 3600, function () {
            return Currency::query()->pluck('usd_rate', 'code')->all();
        });

        if (! array_key_exists($code, $rates)) {
            return null;
        }

        $rate = (float) $rates[$code];

        return $rate > 0 ? $rate : null;
    }

    /** Exchange rates are per user, so each owner gets their own cache entry. */
    public static function ratesCacheKey(?int $userId = null): string
    {
        return self::USD_RATES_CACHE_KEY.':'.($userId ?? Tenancy::id() ?? 'guest');
    }

    /**
     * How many VNĐ one USD is worth, as configured on the Settings page.
     */
    public function usdVndRate(): float
    {
        if ($this->usdVndRate === null) {
            $rate = (float) AppSetting::current()->usd_vnd_rate;
            $this->usdVndRate = $rate > 0 ? $rate : (float) AppSetting::DEFAULT_USD_VND_RATE;
        }

        return $this->usdVndRate;
    }
}
