<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use App\Models\Concerns\CascadesSoftDelete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class GoogleAdsAccount extends Model
{
    use BelongsToOwner, CascadesSoftDelete, SoftDeletes;

    protected $fillable = [
        'name',
        'customer_id',
        'refresh_token',
        'is_active',
        'auto_sync_enabled',
        'last_synced_at',
        'last_sync_error',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'refresh_token' => 'encrypted',
            'is_active' => 'boolean',
            'auto_sync_enabled' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(GoogleAdsCampaign::class);
    }

    public function customerIdDigits(): string
    {
        return preg_replace('/\D+/', '', (string) $this->customer_id) ?: '';
    }
}
