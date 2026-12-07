<?php

namespace Tests\Feature;

use App\Models\AdCost;
use App\Models\AppSetting;
use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use App\Models\Store;
use App\Models\User;
use App\Services\GoogleAdsAutoSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleAdsApiSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Store::query()->firstOrCreate(['name' => 'Project Demo']);
    }

    public function test_guest_cannot_start_google_ads_oauth(): void
    {
        $this->get('/google-ads/oauth/redirect')->assertRedirect('/login');
    }

    public function test_connection_page_loads_for_admin(): void
    {
        $user = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();

        $this->actingAs($user)->get('/google-ads-connection')->assertOk();
    }

    public function test_api_sync_imports_campaign_cost_ctr_and_cpc_for_selected_account(): void
    {
        $account = GoogleAdsAccount::query()->where('customer_id', '123-456-7890')->firstOrFail();
        $account->update(['auto_sync_enabled' => true]);

        AppSetting::current()->update([
            'google_ads_developer_token' => 'dev-token',
            'google_ads_client_id' => 'client-id.apps.googleusercontent.com',
            'google_ads_client_secret' => 'client-secret',
            'google_ads_refresh_token' => 'refresh-token',
            'google_ads_login_customer_id' => '1234567890',
            'google_ads_connected_at' => now(),
        ]);

        $today = now()->toDateString();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.access',
                'expires_in' => 3600,
            ]),
            'https://googleads.googleapis.com/*' => Http::sequence()
                ->push([
                    'results' => [[
                        'customer' => [
                            'descriptiveName' => 'AFF Manager MCC',
                            'currencyCode' => 'USD',
                        ],
                    ]],
                ])
                ->push([
                    'results' => [[
                        'campaign' => [
                            'id' => '555001',
                            'name' => 'Project Demo Search',
                            'status' => 'ENABLED',
                        ],
                        'metrics' => [
                            'costMicros' => '40500000',
                            'impressions' => '1000',
                            'clicks' => '50',
                            'conversions' => 2,
                            'conversionsValue' => 80,
                        ],
                        'segments' => ['date' => $today],
                    ]],
                ]),
        ]);

        $result = app(GoogleAdsAutoSyncService::class)->sync([$account->id]);

        $this->assertStringStartsWith('Đã đồng bộ Google Ads API', $result['message']);
        $this->assertSame(1, $result['costs']);

        $campaign = GoogleAdsCampaign::query()->where('external_campaign_id', '555001')->first();
        $this->assertNotNull($campaign);
        $this->assertSame('Project Demo', $campaign->store?->name);

        $cost = AdCost::query()->where('google_ads_campaign_id', $campaign->id)->whereDate('period_date', $today)->first();
        $this->assertNotNull($cost);
        $this->assertSame('40.50', $cost->cost);
        $this->assertSame(50, $cost->clicks);
        $this->assertEqualsWithDelta(5.0, (float) $cost->ctr, 0.0001);
        $this->assertEqualsWithDelta(0.81, (float) $cost->avg_cpc, 0.0001);
    }
}
