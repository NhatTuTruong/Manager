<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Exchange rates are configured by each user on their own Settings page. */
class Currency extends Model
{
    use BelongsToOwner, SoftDeletes;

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

    public static function codeFromStore(mixed $store): string
    {
        $code = null;

        if ($store instanceof Store) {
            $code = $store->getAttribute('currency');
        } elseif (filled($store) && is_numeric($store)) {
            $code = Store::query()->whereKey($store)->value('currency');
        }

        $code = strtoupper(trim((string) $code));

        return isset(self::STORE_OPTIONS[$code]) ? $code : 'USD';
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
