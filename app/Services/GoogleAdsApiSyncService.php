<?php

namespace App\Services;

use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use Throwable;

class GoogleAdsApiSyncService
{
    public function __construct(
        private GoogleAdsApiClient $api,
        private GoogleAdsCampaignWriter $writer,
    ) {}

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

        $from = now()->subDays((int) config('google-ads.sync_days', 60))->toDateString();
        $to = now()->toDateString();
        $stores = $this->writer->stores();
        $rateWarnings = [];

        foreach ($accounts as $account) {
            try {
                $profile = $this->api->customerProfile($account->customerIdDigits());

                if (blank($account->name) || $account->name === 'Google Ads '.$account->customer_id) {
                    $account->name = $profile['name'];
                }

                $rows = $this->api->campaignDailyPerformance($account->customerIdDigits(), $from, $to);
                $result['files']++;
                $rateError = app(CurrencyConverter::class)->hasRate($profile['currency'])
                    ? null
                    : "Chưa có tỷ giá {$profile['currency']}.";

                foreach ($rows as $row) {
                    $outcome = $this->writer->writeRow($account, $row, $profile['currency'], $stores);

                    if ($outcome === 'saved' || $outcome === 'saved_unmapped') {
                        $result['costs']++;
                    }

                    if ($outcome === 'saved_unmapped') {
                        $result['skipped_unmapped']++;
                    }
                }

                if ($rateError !== null) {
                    $rateWarnings[] = $rateError;
                }

                $account->forceFill([
                    'last_synced_at' => now(),
                    'last_sync_error' => $rateError,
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

            if ($rateWarnings !== []) {
                $result['message'] .= ' '.implode(' ', array_unique($rateWarnings));
            }
        }

        return $result;
    }
}
