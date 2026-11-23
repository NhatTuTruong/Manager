<?php

namespace App\Services;

use App\Models\Currency;
use Illuminate\Support\Facades\Cache;

class CurrencyConverter
{
    public function toUsd(float $amount, string $code = 'USD'): float
    {
        $code = strtoupper($code);

        if ($code === 'USD') {
            return round($amount, 2);
        }

        $rate = $this->rate($code);

        return round($amount * $rate, 2);
    }

    public function rate(string $code): float
    {
        $code = strtoupper($code);

        if ($code === 'USD') {
            return 1.0;
        }

        $rates = Cache::remember('currency_usd_rates', 3600, function () {
            return Currency::query()->pluck('usd_rate', 'code')->all();
        });

        return (float) ($rates[$code] ?? 1);
    }
}
