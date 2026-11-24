<?php

namespace App\Services;

use App\Enums\AdCostSource;
use App\Models\AdCost;
use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use App\Models\Store;
use Illuminate\Support\Collection;
use Throwable;

class GoogleAdsApiSyncService
{
    public function __construct(private GoogleAdsApiClient $api) {}

    /**
     * @param  list<int>|null  $accountIds
     * @return array{files: int, costs: int, campaigns: int, skipped_other_account: int, skipped_unmapped: int, message: string}
     */
    public function sync(?array $accountIds = null): array
    {
        $result = [
            'files' => 0,
            'costs' => 0,
            'campaigns' => 0,
            'skipped_other_account' => 0,
            'skipped_unmapped' => 0,
            'message' => '',
        ];

        if (! $this->api->isConfigured()) {
            $result['message'] = 'Chưa kết nối Google Ads API. Vào Quảng cáo → Kết nối Google Ads.';

            return $result;
        }

        $accounts = GoogleAdsAccount::query()
            ->where('is_active', true)
            ->whereNotNull('customer_id')
            ->when(
                $accountIds !== null,
                fn ($query) => $query->whereIn('id', $accountIds),
                fn ($query) => $query->where('auto_sync_enabled', true),
            )
            ->get();

        if ($accounts->isEmpty()) {
            $result['message'] = 'Chưa chọn tài khoản Google Ads nào để đồng bộ. Bật “Tự động” trên tài khoản cần lấy.';

            return $result;
        }

        $from = now()->subDays((int) config('google-ads.sync_days', 14))->toDateString();
        $to = now()->toDateString();
        $stores = Store::query()->orderByDesc('name')->get(['id', 'name']);

        foreach ($accounts as $account) {
            try {
                $profile = $this->api->customerProfile($account->customerIdDigits());

                if (blank($account->name) || $account->name === 'Google Ads '.$account->customer_id) {
                    $account->name = $profile['name'];
                }

                $rows = $this->api->campaignDailyPerformance($account->customerIdDigits(), $from, $to);
                $result['files']++;

                foreach ($rows as $row) {
                    $campaignData = $row['campaign'] ?? [];
                    $metrics = $row['metrics'] ?? [];
                    $date = (string) (($row['segments']['date'] ?? null) ?: ($row['segments']['Date'] ?? ''));
                    $externalId = (string) ($campaignData['id'] ?? '');
                    $name = (string) ($campaignData['name'] ?? '');

                    if ($externalId === '' || $name === '' || $date === '') {
                        continue;
                    }

                    $campaign = $this->upsertCampaign($account, $externalId, $name, (string) ($campaignData['status'] ?? 'ENABLED'), $stores);

                    if (! $campaign->store_id) {
                        $result['skipped_unmapped']++;

                        continue;
                    }

                    $this->upsertCost($campaign, $date, $metrics, $profile['currency']);
                    $result['costs']++;
                }

                $account->forceFill([
                    'last_synced_at' => now(),
                    'last_sync_error' => null,
                ])->save();
            } catch (Throwable $exception) {
                $account->forceFill(['last_sync_error' => $exception->getMessage()])->save();
                $result['message'] = $exception->getMessage();
            }
        }

        $result['campaigns'] = GoogleAdsCampaign::query()
            ->whereIn('google_ads_account_id', $accounts->pluck('id'))
            ->count();

        if ($result['message'] === '') {
            $result['message'] = "Đã đồng bộ Google Ads API: {$result['costs']} dòng chi phí/Campaign từ {$from} đến {$to}.";
        }

        return $result;
    }

    /**
     * @param  Collection<int, Store>  $stores
     */
    private function upsertCampaign(GoogleAdsAccount $account, string $externalId, string $name, string $status, $stores): GoogleAdsCampaign
    {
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
        $campaign->save();

        return $campaign;
    }

    /**
     * @param  array<string, mixed>  $metrics
     */
    private function upsertCost(GoogleAdsCampaign $campaign, string $date, array $metrics, string $currency): void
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

        $adCost = AdCost::query()
            ->where('google_ads_campaign_id', $campaign->id)
            ->whereDate('period_date', $date)
            ->first();

        if ($adCost) {
            $adCost->fill($attributes)->save();
        } else {
            AdCost::query()->create([
                'google_ads_campaign_id' => $campaign->id,
                'period_date' => $date,
                ...$attributes,
            ]);
        }

        if ($cost > 0 && $campaign->store && ! $campaign->store->has_running_ads) {
            $campaign->store->forceFill(['has_running_ads' => true])->save();
        }
    }

    /**
     * @param  Collection<int, Store>  $stores
     */
    private function matchStore(string $campaignName, $stores): ?Store
    {
        $haystack = mb_strtolower($campaignName);
        $best = null;
        $bestLength = 0;

        foreach ($stores as $store) {
            $needle = mb_strtolower($store->name);

            if (mb_strlen($needle) < 3) {
                continue;
            }

            if (str_contains($haystack, $needle) && mb_strlen($store->name) > $bestLength) {
                $best = $store;
                $bestLength = mb_strlen($store->name);
            }
        }

        return $best;
    }
}
