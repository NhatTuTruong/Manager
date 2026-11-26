<?php

namespace App\Models;

use App\Enums\AdCostSource;
use App\Models\Concerns\BelongsToOwner;
use App\Services\AdCostArchiveService;
use App\Services\CurrencyConverter;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class AdCost extends Model
{
    use BelongsToOwner;

    protected $fillable = [
        'store_id',
        'google_ads_campaign_id',
        'period_date',
        'period_month',
        'source',
        'cost',
        'currency',
        'cost_usd',
        'impressions',
        'clicks',
        'conversions',
        'conversion_value',
        'ctr',
        'avg_cpc',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'period_date' => 'date',
            'source' => AdCostSource::class,
            'cost' => 'decimal:2',
            'cost_usd' => 'decimal:2',
            'conversion_value' => 'decimal:2',
            'ctr' => 'decimal:4',
            'avg_cpc' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (AdCost $adCost): void {
            static::ensureMonthIsOpen($adCost->period_date, $adCost->user_id);

            if ($adCost->exists && $adCost->isDirty('period_date')) {
                static::ensureMonthIsOpen($adCost->getOriginal('period_date'), $adCost->user_id);
            }

            if ($adCost->period_date && (blank($adCost->period_month) || $adCost->isDirty('period_date'))) {
                $adCost->period_month = $adCost->period_date->format('Y-m');
            }

            if ($adCost->cost !== null) {
                $adCost->cost_usd = app(CurrencyConverter::class)
                    ->toUsd((float) $adCost->cost, $adCost->currency ?? 'USD');
            }

            if ($adCost->impressions && $adCost->clicks) {
                $adCost->ctr = round(($adCost->clicks / $adCost->impressions) * 100, 4);
            }

            if ($adCost->avg_cpc === null && $adCost->clicks && $adCost->cost) {
                $adCost->avg_cpc = round(((float) $adCost->cost) / $adCost->clicks, 4);
            }
        });

        static::deleting(function (AdCost $adCost): void {
            static::ensureMonthIsOpen($adCost->period_date, $adCost->user_id);
        });
    }

    private static function ensureMonthIsOpen(?DateTimeInterface $date, ?int $userId): void
    {
        if ($date && app(AdCostArchiveService::class)->isClosed($date->format('Y-m'), $userId)) {
            throw ValidationException::withMessages(['period_date' => 'Tháng chi phí đã chốt. Hãy mở lại tháng trước khi sửa hoặc xóa.']);
        }
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(GoogleAdsCampaign::class, 'google_ads_campaign_id');
    }

    public function isMonthClosed(): bool
    {
        return $this->period_date !== null
            && app(AdCostArchiveService::class)->isClosed($this->period_date->format('Y-m'), $this->user_id);
    }
}
