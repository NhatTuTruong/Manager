<?php

namespace App\Services;

use App\Enums\AdCostSource;
use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use App\Models\Store;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Stores Google Ads campaign rows (API or Ads Script shape) as campaigns and daily ad costs.
 */
class GoogleAdsCampaignWriter
{
    public function __construct(private AdCostArchiveService $archive) {}

    /**
     * Stores ordered so that longer names are preferred when matching campaign names.
     *
     * @return Collection<int, Store>
     */
    public function stores(): Collection
    {
        return Store::query()->orderByDesc('name')->get(['id', 'name']);
    }

    /**
     * Save one campaign performance row.
     *
     * @param  array{campaign?: array<string, mixed>, segments?: array<string, mixed>, metrics?: array<string, mixed>}  $row
     * @param  Collection<int, Store>  $stores
     * @return 'saved'|'unmapped'|'invalid'|'closed'|'zero_cost'
     */
    public function writeRow(GoogleAdsAccount $account, array $row, string $currency, Collection $stores): string
    {
        $campaignData = $row['campaign'] ?? [];
        $date = (string) (($row['segments']['date'] ?? null) ?: ($row['segments']['Date'] ?? ''));
        $externalId = (string) ($campaignData['id'] ?? '');
        $name = (string) ($campaignData['name'] ?? '');

        if ($externalId === '' || $name === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return 'invalid';
        }

        $campaign = $this->upsertCampaign(
            $account,
            $externalId,
            $name,
            (string) ($campaignData['status'] ?? 'ENABLED'),
            $stores,
            $this->budgetUsdFromPayload($row, $currency),
        );

        if (! $campaign->store_id) {
            return 'unmapped';
        }

        return $this->upsertCost($campaign, $date, $row['metrics'] ?? [], $currency);
    }

    /**
     * @param  Collection<int, Store>  $stores
     */
    public function upsertCampaign(
        GoogleAdsAccount $account,
        string $externalId,
        string $name,
        string $status,
        Collection $stores,
        ?float $budgetUsd = null,
    ): GoogleAdsCampaign {
        $campaign = GoogleAdsCampaign::query()->firstOrNew([
            'google_ads_account_id' => $account->id,
            'external_campaign_id' => $externalId,
        ]);

        if (! $campaign->exists) {
            $campaign->allocation_percent = 100;
        }

        $storeId = $campaign->store_id ?: $this->matchStore($name, $stores)?->id;
        $folded = strtolower($status);

        $campaign->fill([
            'name' => $name,
            'status' => match (true) {
                str_contains($folded, 'pause') => 'paused',
                str_contains($folded, 'remove') => 'removed',
                default => 'enabled',
            },
            'store_id' => $storeId,
        ]);

        if ($budgetUsd !== null) {
            $campaign->budget_usd = $budgetUsd;
        }

        $campaign->save();

        return $campaign;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function budgetUsdFromPayload(array $payload, string $currency = 'USD'): ?float
    {
        $campaign = is_array($payload['campaign'] ?? null) ? $payload['campaign'] : $payload;
        $micros = $campaign['budgetMicros']
            ?? $campaign['budget_micros']
            ?? data_get($campaign, 'campaignBudget.amountMicros')
            ?? data_get($campaign, 'campaign_budget.amount_micros')
            ?? data_get($payload, 'campaignBudget.amountMicros')
            ?? data_get($payload, 'campaign_budget.amount_micros');

        if ($micros !== null && $micros !== '') {
            $amount = ((float) $micros) / 1_000_000;

            return $amount > 0
                ? app(CurrencyConverter::class)->toUsd($amount, $currency)
                : null;
        }

        $amount = $campaign['budget'] ?? $payload['budget'] ?? null;

        if ($amount === null || $amount === '') {
            return null;
        }

        $parsed = (float) $amount;

        return $parsed > 0
            ? app(CurrencyConverter::class)->toUsd($parsed, $currency)
            : null;
    }

    /**
     * @param  array<string, mixed>  $metrics
     * @return 'saved'|'closed'|'zero_cost'
     */
    public function upsertCost(GoogleAdsCampaign $campaign, string $date, array $metrics, string $currency): string
    {
        $costMicros = (float) ($metrics['costMicros'] ?? $metrics['cost_micros'] ?? 0);
        $cost = round($costMicros / 1_000_000, 2);
        $impressions = (int) ($metrics['impressions'] ?? 0);
        $clicks = (int) ($metrics['clicks'] ?? 0);
        $conversions = (int) round((float) ($metrics['conversions'] ?? 0));
        $conversionValue = (float) ($metrics['conversionsValue'] ?? $metrics['conversions_value'] ?? 0);

        $attributes = [
            'store_id' => $campaign->store_id,
            'source' => AdCostSource::GoogleAds,
            'cost' => $cost,
            'currency' => $currency,
            'impressions' => $impressions,
            'clicks' => $clicks,
            'conversions' => $conversions,
            'conversion_value' => $conversionValue,
        ];

        return $this->archive->importCost($campaign->id, $date, $attributes);
    }

    /**
     * @param  Collection<int, Store>  $stores
     */
    public function matchStore(string $campaignName, Collection $stores): ?Store
    {
        $haystack = $this->normalizeName($campaignName);
        $best = null;
        $bestLength = 0;

        foreach ($stores as $store) {
            $needle = $this->normalizeName((string) $store->name);

            if (mb_strlen($needle) < 3 || ! preg_match('/(?:^| )'.preg_quote($needle, '/').'(?:$| )/u', $haystack)) {
                continue;
            }

            if (mb_strlen($needle) > $bestLength) {
                $best = $store;
                $bestLength = mb_strlen($needle);
            }
        }

        return $best;
    }

    private function normalizeName(string $name): string
    {
        $name = Str::ascii($name);
        $name = mb_strtolower($name);
        $name = preg_replace('/[^\pL\pN]+/u', ' ', $name) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    }
}
