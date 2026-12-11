<?php

namespace App\Services;

use App\Models\GoogleAdsCampaign;
use App\Models\GoogleAdsKeyword;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

class GoogleAdsKeywordReport
{
    public function __construct(private GoogleAdsApiClient $api) {}

    /**
     * @return array{keywords: list<array{text: string, match_label: string, ad_group: string, impressions_label: string, clicks_label: string, cpc_label: string}>, period: string, message: ?string}
     */
    public function forCampaign(GoogleAdsCampaign $campaign): array
    {
        $days = max(1, (int) config('google-ads.sync_days', 60));
        $from = now()->subDays($days - 1)->toDateString();
        $to = now()->toDateString();
        $period = Carbon::parse($from)->format('d/m/Y').' – '.Carbon::parse($to)->format('d/m/Y');
        $empty = [
            'keywords' => [],
            'period' => $period,
            'message' => null,
        ];

        $stored = $this->storedKeywords($campaign);

        if ($stored !== null) {
            return $stored;
        }

        $campaign->loadMissing('account');
        $customerId = $campaign->account?->customerIdDigits() ?? '';
        $campaignId = preg_replace('/\D+/', '', (string) $campaign->external_campaign_id) ?: '';

        if ($campaignId === '') {
            $empty['message'] = 'Chiến dịch chưa có Campaign ID, nên chưa lấy được từ khóa.';

            return $empty;
        }

        if ($customerId === '') {
            $empty['message'] = 'Tài khoản Google Ads chưa có mã khách hàng.';

            return $empty;
        }

        if (! $this->api->isConfigured()) {
            $empty['message'] = 'Chưa có từ khóa. Vào Kết nối Google Ads, sao chép script mới và chạy một lần trong Google Ads.';

            return $empty;
        }

        $cacheKey = 'google-ads-keywords:'.$customerId.':'.$campaignId.':'.$from.':'.$to;
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $cached;
        }

        try {
            $rows = $this->api->campaignKeywords($customerId, $campaignId, $from, $to);
        } catch (Throwable $exception) {
            $empty['message'] = $exception->getMessage();

            return $empty;
        }

        $keywords = [];

        foreach ($rows as $row) {
            $text = trim((string) (data_get($row, 'adGroupCriterion.keyword.text') ?? data_get($row, 'ad_group_criterion.keyword.text') ?? ''));

            if ($text === '') {
                continue;
            }

            $match = strtoupper((string) (data_get($row, 'adGroupCriterion.keyword.matchType') ?? data_get($row, 'ad_group_criterion.keyword.match_type') ?? ''));
            $clicks = (int) (data_get($row, 'metrics.clicks') ?? 0);
            $impressions = (int) (data_get($row, 'metrics.impressions') ?? 0);
            $micros = data_get($row, 'metrics.averageCpc') ?? data_get($row, 'metrics.average_cpc');
            $currency = strtoupper((string) (data_get($row, 'customer.currencyCode') ?? data_get($row, 'customer.currency_code') ?? $campaign->budget_currency ?? 'USD')) ?: 'USD';
            $cpc = ($clicks > 0 && is_numeric($micros)) ? ((float) $micros) / 1_000_000 : null;

            $keywords[] = [
                'text' => $text,
                'match_label' => $this->matchLabel($match),
                'ad_group' => trim((string) (data_get($row, 'adGroup.name') ?? data_get($row, 'ad_group.name') ?? '')),
                'clicks' => $clicks,
                'impressions' => $impressions,
                'cpc_label' => $cpc === null ? '—' : Money::currency($cpc, $currency),
            ];
        }

        usort($keywords, function (array $left, array $right): int {
            $byClicks = $right['clicks'] <=> $left['clicks'];

            return $byClicks !== 0 ? $byClicks : strcasecmp($left['text'], $right['text']);
        });

        $limited = count($keywords) > 500;
        $keywords = array_slice($keywords, 0, 500);
        $keywords = array_map(function (array $keyword): array {
            $keyword['impressions_label'] = $this->countLabel((int) $keyword['impressions']);
            $keyword['clicks_label'] = $this->countLabel((int) $keyword['clicks']);
            unset($keyword['impressions'], $keyword['clicks']);

            return $keyword;
        }, $keywords);

        $result = [
            'keywords' => array_values($keywords),
            'period' => $period,
            'message' => match (true) {
                $keywords === [] => 'Không có từ khóa trong khoảng này.',
                $limited => 'Hiển thị 500 từ khóa có nhiều lượt nhấp nhất.',
                default => null,
            },
        ];

        Cache::put($cacheKey, $result, now()->addMinutes(10));

        return $result;
    }

    /**
     * @return array{keywords: list<array{text: string, match_label: string, ad_group: string, impressions_label: string, clicks_label: string, cpc_label: string}>, period: string, message: ?string}|null
     */
    private function storedKeywords(GoogleAdsCampaign $campaign): ?array
    {
        $stored = $campaign->keywords()->orderByDesc('clicks')->orderBy('keyword')->get();

        if ($stored->isEmpty()) {
            return null;
        }

        $first = $stored->first();
        $period = ($first->period_from && $first->period_to)
            ? $first->period_from->format('d/m/Y').' – '.$first->period_to->format('d/m/Y')
            : '';

        return [
            'keywords' => $stored->map(fn (GoogleAdsKeyword $keyword): array => [
                'text' => $keyword->keyword,
                'match_label' => $this->matchLabel((string) $keyword->match_type),
                'ad_group' => $keyword->ad_group_name,
                'impressions_label' => $this->countLabel((int) $keyword->impressions),
                'clicks_label' => $this->countLabel((int) $keyword->clicks),
                'cpc_label' => $keyword->average_cpc === null
                    ? '—'
                    : Money::currency((float) $keyword->average_cpc, $keyword->currency),
            ])->all(),
            'period' => $period,
            'message' => null,
        ];
    }

    private function countLabel(int $count): string
    {
        return number_format($count, 0, ',', '.');
    }

    private function matchLabel(string $match): string
    {
        return match ($match) {
            'EXACT' => 'Khớp chính xác',
            'PHRASE' => 'Khớp cụm từ',
            'BROAD' => 'Khớp rộng',
            default => '',
        };
    }
}
