<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppSetting extends Model
{
    protected $fillable = [
        'loss_warning_usd',
        'loss_stop_usd',
        'roi_scale_up_percent',
        'no_order_warning_days',
        'base_currency',
        'reminder_days',
        'auto_reminders_enabled',
        'google_ads_developer_token',
        'google_ads_client_id',
        'google_ads_client_secret',
        'google_ads_refresh_token',
        'google_ads_login_customer_id',
        'google_ads_connected_email',
        'google_ads_connected_at',
    ];

    protected function casts(): array
    {
        return [
            'loss_warning_usd' => 'decimal:2',
            'loss_stop_usd' => 'decimal:2',
            'roi_scale_up_percent' => 'decimal:2',
            'no_order_warning_days' => 'integer',
            'reminder_days' => 'array',
            'auto_reminders_enabled' => 'boolean',
            'google_ads_developer_token' => 'encrypted',
            'google_ads_client_secret' => 'encrypted',
            'google_ads_refresh_token' => 'encrypted',
            'google_ads_connected_at' => 'datetime',
        ];
    }

    public function googleAdsApiReady(): bool
    {
        return filled($this->google_ads_developer_token)
            && filled($this->google_ads_client_id)
            && filled($this->google_ads_client_secret)
            && filled($this->google_ads_refresh_token);
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate(
            ['id' => 1],
            [
                'loss_warning_usd' => 50,
                'loss_stop_usd' => 100,
                'roi_scale_up_percent' => 50,
                'no_order_warning_days' => 30,
                'base_currency' => 'USD',
                'reminder_days' => [15, 30],
                'auto_reminders_enabled' => false,
            ],
        );
    }
}
