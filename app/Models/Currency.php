<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Model;

/** Exchange rates are configured by each user on their own Settings page. */
class Currency extends Model
{
    use BelongsToOwner;

    public static function isPersonalToOwner(): bool
    {
        return true;
    }

    public const STORE_OPTIONS = [
        'USD' => 'USD',
        'EUR' => 'EUR',
        'GBP' => 'GBP',
        'CAD' => 'CAD',
        'VND' => 'VND',
        'AUD' => 'AUD',
        'CHF' => 'CHF',
        'JPY' => 'JPY',
        'CNY' => 'CNY',
        'SGD' => 'SGD',
    ];

    /** @return list<string> */
    public static function configurableUsdRateCodes(): array
    {
        return array_keys(array_diff_key(self::STORE_OPTIONS, ['USD' => true, 'VND' => true]));
    }

    protected $fillable = [
        'code',
        'name',
        'symbol',
        'usd_rate',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'usd_rate' => 'decimal:8',
            'is_active' => 'boolean',
        ];
    }
}
