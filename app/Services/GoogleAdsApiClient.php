<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleAdsApiClient
{
    public function isConfigured(?AppSetting $settings = null): bool
    {
        $settings ??= AppSetting::current();

        return filled($settings->google_ads_developer_token)
            && filled($settings->google_ads_client_id)
            && filled($settings->google_ads_client_secret)
            && filled($settings->google_ads_refresh_token);
    }

    /**
     * @return list<string>
     */
    public function listAccessibleCustomerIds(): array
    {
        $payload = $this->request('GET', 'customers:listAccessibleCustomers', withLogin: false);
        $names = $payload['resourceNames'] ?? [];
        $ids = [];

        foreach ($names as $name) {
            if (preg_match('/customers\/(\d+)/', (string) $name, $matches)) {
                $ids[] = $matches[1];
            }
        }

        return $ids;
    }

    /**
     * @return array{name: string, currency: string}
     */
    public function customerProfile(string $customerId): array
    {
        $rows = $this->search($customerId, 'SELECT customer.descriptive_name, customer.currency_code FROM customer LIMIT 1');
        $customer = $rows[0]['customer'] ?? [];

        return [
            'name' => (string) ($customer['descriptiveName'] ?? $customer['descriptive_name'] ?? 'Google Ads '.$customerId),
            'currency' => strtoupper((string) ($customer['currencyCode'] ?? $customer['currency_code'] ?? 'USD')) ?: 'USD',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function campaignDailyPerformance(string $customerId, string $fromDate, string $toDate): array
    {
        $query = <<<GQL
SELECT
  campaign.id,
  campaign.name,
  campaign.status,
  campaign_budget.amount_micros,
  segments.date,
  metrics.cost_micros,
  metrics.impressions,
  metrics.clicks,
  metrics.conversions,
  metrics.conversions_value
FROM campaign
WHERE segments.date BETWEEN '{$fromDate}' AND '{$toDate}'
GQL;

        return $this->search($customerId, $query);
    }

    /**
     * Keywords and average CPC for one campaign, aggregated over the date range.
     *
     * @return list<array<string, mixed>>
     */
    public function campaignKeywords(string $customerId, string $campaignId, string $fromDate, string $toDate): array
    {
        $campaignId = preg_replace('/\D+/', '', $campaignId) ?: '';
        $fromDate = $this->reportDate($fromDate);
        $toDate = $this->reportDate($toDate);

        if ($campaignId === '') {
            return [];
        }

        $query = <<<GQL
SELECT
  ad_group.name,
  ad_group_criterion.keyword.text,
  ad_group_criterion.keyword.match_type,
  metrics.average_cpc,
  metrics.impressions,
  metrics.clicks,
  customer.currency_code
FROM keyword_view
WHERE campaign.id = {$campaignId}
  AND segments.date BETWEEN '{$fromDate}' AND '{$toDate}'
  AND ad_group_criterion.status != 'REMOVED'
  AND ad_group_criterion.negative = FALSE
ORDER BY metrics.clicks DESC
LIMIT 500
GQL;

        return $this->search($customerId, $query);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function search(string $customerId, string $query): array
    {
        $customerId = preg_replace('/\D+/', '', $customerId) ?: '';
        $rows = [];
        $pageToken = null;

        do {
            $body = ['query' => $query];

            if ($pageToken) {
                $body['pageToken'] = $pageToken;
            }

            $payload = $this->request('POST', "customers/{$customerId}/googleAds:search", $body, $customerId, true);
            $rows = array_merge($rows, $payload['results'] ?? []);
            $pageToken = $payload['nextPageToken'] ?? $payload['next_page_token'] ?? null;
        } while (filled($pageToken));

        return $rows;
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $body = null, ?string $loginCustomerId = null, bool $withLogin = true): array
    {
        $settings = AppSetting::current();
        $version = (string) config('google-ads.api_version', 'v21');
        $url = "https://googleads.googleapis.com/{$version}/{$path}";
        $login = $withLogin
            ? (preg_replace('/\D+/', '', (string) ($settings->google_ads_login_customer_id ?: $loginCustomerId)) ?: null)
            : null;

        $pending = Http::timeout(60)
            ->acceptJson()
            ->withToken($this->accessToken($settings))
            ->withHeaders(array_filter([
                'developer-token' => $settings->google_ads_developer_token,
                'login-customer-id' => $login,
            ]));

        $response = $method === 'GET'
            ? $pending->get($url)
            : $pending->post($url, $body ?? []);

        return $this->decode($response);
    }

    private function accessToken(AppSetting $settings): string
    {
        $cacheKey = 'google-ads-access-token:'.sha1((string) $settings->google_ads_refresh_token);

        $cached = Cache::get($cacheKey);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
            'client_id' => $settings->google_ads_client_id,
            'client_secret' => $settings->google_ads_client_secret,
            'refresh_token' => $settings->google_ads_refresh_token,
            'grant_type' => 'refresh_token',
        ]);

        $payload = $this->decode($response);
        $token = (string) ($payload['access_token'] ?? '');

        if ($token === '') {
            throw new RuntimeException('Google Ads không cấp access token. Kết nối lại tài khoản.');
        }

        Cache::put($cacheKey, $token, now()->addSeconds(max(60, ((int) ($payload['expires_in'] ?? 3600)) - 120)));

        return $token;
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        $payload = $response->json() ?? [];

        if ($response->successful()) {
            return is_array($payload) ? $payload : [];
        }

        $message = $payload['error']['message'] ?? $response->body();

        if (isset($payload['error']['details'][0]['errors'][0]['message'])) {
            $message = $payload['error']['details'][0]['errors'][0]['message'];
        }

        throw new RuntimeException('Google Ads API: '.(is_string($message) ? $message : 'lỗi không xác định').' (HTTP '.$response->status().')');
    }

    private function reportDate(string $date): string
    {
        $parsed = Carbon::createFromFormat('Y-m-d', $date);

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new RuntimeException('Khoảng ngày lấy từ khóa không hợp lệ.');
        }

        return $date;
    }
}
