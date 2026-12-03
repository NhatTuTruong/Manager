<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use App\Services\CurrencyConverter;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Model;

/** Each user has their own settings row (thresholds, exchange rate, Google Ads keys). */
class AppSetting extends Model
{
    use BelongsToOwner;

    /** Fallback for "1 USD = X VNĐ" when no rate has been configured. */
    public const DEFAULT_USD_VND_RATE = 26000;

    public static function isPersonalToOwner(): bool
    {
        return true;
    }

    /** Finds the user whose Google Ads Script secret matches; secrets are encrypted, so compare in PHP. */
    public static function ownerOfScriptSecret(string $secret): ?int
    {
        if ($secret === '') {
            return null;
        }

        foreach (static::withoutGlobalScopes()->whereNotNull('user_id')->whereNotNull('google_ads_script_secret')->cursor() as $settings) {
            $stored = (string) $settings->google_ads_script_secret;

            if ($stored !== '' && hash_equals($stored, $secret)) {
                return (int) $settings->user_id;
            }
        }

        return null;
    }

    protected $fillable = [
        'loss_warning_usd',
        'loss_stop_usd',
        'roi_scale_up_percent',
        'no_order_warning_days',
        'base_currency',
        'usd_vnd_rate',
        'reminder_days',
        'auto_reminders_enabled',
        'show_table_avatars',
        'employees_can_create_stores',
        'google_ads_developer_token',
        'google_ads_client_id',
        'google_ads_client_secret',
        'google_ads_refresh_token',
        'google_ads_login_customer_id',
        'google_ads_connected_email',
        'google_ads_connected_at',
        'google_ads_script_secret',
    ];

    protected function casts(): array
    {
        return [
            'loss_warning_usd' => 'decimal:2',
            'loss_stop_usd' => 'decimal:2',
            'roi_scale_up_percent' => 'decimal:2',
            'no_order_warning_days' => 'integer',
            'usd_vnd_rate' => 'decimal:2',
            'reminder_days' => 'array',
            'auto_reminders_enabled' => 'boolean',
            'show_table_avatars' => 'boolean',
            'employees_can_create_stores' => 'boolean',
            'google_ads_developer_token' => 'encrypted',
            'google_ads_client_secret' => 'encrypted',
            'google_ads_refresh_token' => 'encrypted',
            'google_ads_connected_at' => 'datetime',
            'google_ads_script_secret' => 'encrypted',
        ];
    }

    /**
     * Drop the request-scoped converter so a changed exchange rate applies immediately.
     */
    protected static function booted(): void
    {
        static::saved(function (): void {
            app()->forgetInstance(CurrencyConverter::class);
        });
    }

    public function googleAdsApiReady(): bool
    {
        return filled($this->google_ads_developer_token)
            && filled($this->google_ads_client_id)
            && filled($this->google_ads_client_secret)
            && filled($this->google_ads_refresh_token);
    }

    /**
     * Settings of the current owner (see Tenancy), created with defaults on first use.
     */
    public static function current(): self
    {
        $userId = Tenancy::id();

        if ($userId === null) {
            return static::query()->orderBy('id')->first() ?? new static(static::defaults());
        }

        return static::query()->firstOrCreate(['user_id' => $userId], static::defaults());
    }

    /** @return array<string, mixed> */
    private static function defaults(): array
    {
        return [
            'loss_warning_usd' => 50,
            'loss_stop_usd' => 100,
            'roi_scale_up_percent' => 50,
            'no_order_warning_days' => 30,
            'base_currency' => 'USD',
            'usd_vnd_rate' => self::DEFAULT_USD_VND_RATE,
            'reminder_days' => [15, 30],
            'auto_reminders_enabled' => false,
            'show_table_avatars' => true,
            'employees_can_create_stores' => true,
        ];
    }

    public static function employeesCanCreateStores(): bool
    {
        $value = static::withoutGlobalScopes()
            ->orderByDesc('updated_at')
            ->value('employees_can_create_stores');

        return $value === null ? true : (bool) $value;
    }
}
