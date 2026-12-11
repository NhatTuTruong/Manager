<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class GoogleAdsCampaign extends Model
{
    use BelongsToOwner, SoftDeletes;

    protected $fillable = [
        'google_ads_account_id',
        'store_id',
        'external_campaign_id',
        'name',
        'status',
        'allocation_percent',
        'budget_usd',
        'budget_amount',
        'budget_currency',
    ];

    protected static function booted(): void
    {
        static::saved(function (GoogleAdsCampaign $campaign): void {
            if ($campaign->store_id === null || ! $campaign->wasChanged('store_id')) {
                return;
            }

            AdCost::query()
                ->where('google_ads_campaign_id', $campaign->id)
                ->where(function ($query) use ($campaign): void {
                    $query->whereNull('store_id')
                        ->orWhere('store_id', '!=', $campaign->store_id);
                })
                ->update(['store_id' => $campaign->store_id]);

            $hasSpend = AdCost::query()
                ->where('google_ads_campaign_id', $campaign->id)
                ->where('cost', '>', 0)
                ->exists();
            $store = $campaign->store()->first();

            if ($hasSpend && $store && ! $store->has_running_ads) {
                $store->forceFill(['has_running_ads' => true])->save();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'allocation_percent' => 'decimal:2',
            'budget_usd' => 'decimal:2',
            'budget_amount' => 'decimal:2',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(GoogleAdsAccount::class, 'google_ads_account_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function adCosts(): HasMany
    {
        return $this->hasMany(AdCost::class);
    }

    public function keywords(): HasMany
    {
        return $this->hasMany(GoogleAdsKeyword::class);
    }

    public function storeCampaigns(): HasMany
    {
        return $this->hasMany(self::class, 'store_id', 'store_id');
    }
}
