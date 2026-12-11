<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoogleAdsKeyword extends Model
{
    protected $fillable = [
        'google_ads_campaign_id',
        'ad_group_name',
        'keyword',
        'match_type',
        'identity_hash',
        'average_cpc',
        'currency',
        'clicks',
        'impressions',
        'period_from',
        'period_to',
    ];

    protected function casts(): array
    {
        return [
            'average_cpc' => 'decimal:6',
            'clicks' => 'integer',
            'impressions' => 'integer',
            'period_from' => 'date',
            'period_to' => 'date',
        ];
    }

    public static function identity(string $adGroup, string $keyword, string $matchType): string
    {
        return hash('sha256', $adGroup."\n".$keyword."\n".$matchType);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(GoogleAdsCampaign::class, 'google_ads_campaign_id');
    }
}
