<?php

namespace App\Models;

use App\Enums\AdCostSource;
use App\Models\Concerns\BelongsToOwner;
use App\Services\AdCostArchiveService;
use App\Services\CurrencyConverter;
use App\Services\FinanceMonthService;
use App\Support\Tenancy;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class AdCost extends Model
{
    use BelongsToOwner, SoftDeletes;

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
        'conversion_value_usd',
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
            'conversion_value_usd' => 'decimal:2',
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
                $currency = $adCost->currency ?? 'USD';
                $converter = app(CurrencyConverter::class);
                $adCost->cost_usd = $converter->toUsdIfRated((float) $adCost->cost, $currency);
                $adCost->conversion_value_usd = $converter->toUsdIfRated((float) ($adCost->conversion_value ?? 0), $currency);
            }

            if ($adCost->impressions && $adCost->clicks) {
                $adCost->ctr = round(($adCost->clicks / $adCost->impressions) * 100, 4);
            }

            if ($adCost->avg_cpc === null && $adCost->clicks && $adCost->cost) {
                $adCost->avg_cpc = round(((float) $adCost->cost) / $adCost->clicks, 4);
            }
        });

        static::deleting(function (AdCost $adCost): void {
            if ($adCost->isForceDeleting()) {
                return;
            }

            static::ensureMonthIsOpen($adCost->period_date, $adCost->user_id);
        });
    }

    private static function ensureMonthIsOpen(?DateTimeInterface $date, ?int $userId): void
    {
        if (! $date) {
            return;
        }

        $month = $date->format('Y-m');

        if (app(FinanceMonthService::class)->isClosed($month) || app(AdCostArchiveService::class)->isClosed($month, $userId)) {
            throw ValidationException::withMessages(['period_date' => 'Tháng đã chốt. Hãy mở lại tháng trước khi sửa hoặc xóa.']);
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

    /**
     * Count a shared Google Ads campaign/day only once across employee connections.
     * Manual costs and campaigns without external identifiers remain independent.
     */
    public function scopeWithoutDuplicateConnections(Builder $query): Builder
    {
        $query->whereNotNull($query->qualifyColumn('store_id'));

        $query->whereNotExists(function (\Illuminate\Database\Query\Builder $duplicates): void {
            $duplicates->selectRaw('1')
                ->from('ad_costs as duplicate_costs')
                ->join('google_ads_campaigns as duplicate_campaigns', 'duplicate_campaigns.id', '=', 'duplicate_costs.google_ads_campaign_id')
                ->join('google_ads_accounts as duplicate_accounts', 'duplicate_accounts.id', '=', 'duplicate_campaigns.google_ads_account_id')
                ->join('google_ads_campaigns as original_campaigns', 'original_campaigns.id', '=', 'ad_costs.google_ads_campaign_id')
                ->join('google_ads_accounts as original_accounts', 'original_accounts.id', '=', 'original_campaigns.google_ads_account_id')
                ->whereColumn('duplicate_costs.store_id', 'ad_costs.store_id')
                ->whereColumn('duplicate_costs.period_date', 'ad_costs.period_date')
                ->whereColumn('duplicate_costs.source', 'ad_costs.source')
                ->whereColumn('duplicate_campaigns.external_campaign_id', 'original_campaigns.external_campaign_id')
                ->whereNull('duplicate_costs.deleted_at')
                ->whereNull('duplicate_campaigns.deleted_at')
                ->whereNull('duplicate_accounts.deleted_at')
                ->whereNull('original_campaigns.deleted_at')
                ->whereNull('original_accounts.deleted_at')
                ->whereNotNull('original_campaigns.external_campaign_id')
                ->where('original_campaigns.external_campaign_id', '!=', '')
                ->whereNotNull('original_accounts.customer_id')
                ->where('original_accounts.customer_id', '!=', '')
                ->whereRaw("REPLACE(REPLACE(duplicate_accounts.customer_id, '-', ''), ' ', '') = REPLACE(REPLACE(original_accounts.customer_id, '-', ''), ' ', '')")
                ->where(function (\Illuminate\Database\Query\Builder $newer): void {
                    $newer->whereColumn('duplicate_costs.updated_at', '>', 'ad_costs.updated_at')
                        ->orWhere(function (\Illuminate\Database\Query\Builder $tie): void {
                            $tie->whereColumn('duplicate_costs.updated_at', 'ad_costs.updated_at')
                                ->whereColumn('duplicate_costs.id', '>', 'ad_costs.id');
                        });
                });

            if (! Tenancy::viewsAll() && Tenancy::id() !== null) {
                $duplicates->where('duplicate_accounts.user_id', Tenancy::id());
            }
        });

        return $query;
    }

    public function isMonthClosed(): bool
    {
        if ($this->period_date === null) {
            return false;
        }

        $month = $this->period_date->format('Y-m');

        return app(FinanceMonthService::class)->isClosed($month)
            || app(AdCostArchiveService::class)->isClosed($month, $this->user_id);
    }
}
