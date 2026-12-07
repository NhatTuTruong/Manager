<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use App\Models\Scopes\OwnerScope;
use App\Services\CurrencyConverter;
use App\Support\DisplayCurrency;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Each user has their own settings row (thresholds, exchange rate, Google Ads keys). */
class AppSetting extends Model
{
    use BelongsToOwner, SoftDeletes;

    /** Fallback for "1 USD = X VNĐ" when no rate has been configured. */
    public const DEFAULT_USD_VND_RATE = 26000;

    /** @var list<int> */
    public const TABLE_PAGE_SIZES = [10, 25, 50];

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

        foreach (static::withoutGlobalScope(OwnerScope::class)->whereNotNull('user_id')->whereNotNull('google_ads_script_secret')->cursor() as $settings) {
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
        'ads_spend_warning_usd',
        'ads_spend_warning_vnd',
        'pending_commission_overdue_days',
        'base_currency',
        'usd_vnd_rate',
        'reminder_days',
        'reminder_send_time',
        'auto_reminders_enabled',
        'show_table_avatars',
        'display_currency',
        'table_records_per_page',
        'employees_can_create_stores',
        'employees_can_create_commissions',
        'employees_can_create_payments',
        'employees_can_create_ad_costs',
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
            'ads_spend_warning_usd' => 'decimal:2',
            'ads_spend_warning_vnd' => 'decimal:2',
            'pending_commission_overdue_days' => 'integer',
            'usd_vnd_rate' => 'decimal:2',
            'reminder_days' => 'array',
            'auto_reminders_enabled' => 'boolean',
            'show_table_avatars' => 'boolean',
            'table_records_per_page' => 'integer',
            'employees_can_create_stores' => 'boolean',
            'employees_can_create_commissions' => 'boolean',
            'employees_can_create_payments' => 'boolean',
            'employees_can_create_ad_costs' => 'boolean',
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
        static::saved(function (AppSetting $setting): void {
            app()->forgetInstance(CurrencyConverter::class);

            if ($setting->wasChanged('display_currency')) {
                DisplayCurrency::flush();
            }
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
            'ads_spend_warning_usd' => 10,
            'ads_spend_warning_vnd' => 250000,
            'pending_commission_overdue_days' => 14,
            'base_currency' => 'USD',
            'usd_vnd_rate' => self::DEFAULT_USD_VND_RATE,
            'reminder_days' => [15, 30],
            'reminder_send_time' => '08:00:00',
            'auto_reminders_enabled' => false,
            'show_table_avatars' => true,
            'display_currency' => 'USD',
            'table_records_per_page' => 50,
            'employees_can_create_stores' => true,
            'employees_can_create_commissions' => true,
            'employees_can_create_payments' => true,
            'employees_can_create_ad_costs' => true,
        ];
    }

    /** @var list<string> */
    public const EMPLOYEE_CREATE_FLAGS = [
        'employees_can_create_stores',
        'employees_can_create_commissions',
        'employees_can_create_payments',
        'employees_can_create_ad_costs',
    ];

    public static function employeesCanCreateStores(): bool
    {
        return static::employeesCanCreate('employees_can_create_stores');
    }

    public static function employeesCanCreate(string $column): bool
    {
        if (! in_array($column, self::EMPLOYEE_CREATE_FLAGS, true)) {
            return false;
        }

        $value = static::withoutGlobalScope(OwnerScope::class)
            ->orderByDesc('updated_at')
            ->value($column);

        return $value === null ? true : (bool) $value;
    }

    public static function tableRecordsPerPage(): int
    {
        $size = (int) (static::current()->table_records_per_page ?? 50);

        return in_array($size, static::TABLE_PAGE_SIZES, true) ? $size : 50;
    }
}
