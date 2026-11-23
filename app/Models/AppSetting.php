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
        ];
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
