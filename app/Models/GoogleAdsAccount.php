<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoogleAdsAccount extends Model
{
    protected $fillable = [
        'name',
        'customer_id',
        'refresh_token',
        'is_active',
        'last_synced_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'refresh_token' => 'encrypted',
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(GoogleAdsCampaign::class);
    }
}
