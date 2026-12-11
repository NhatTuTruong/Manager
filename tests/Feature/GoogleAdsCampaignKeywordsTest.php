<?php

namespace Tests\Feature;

use App\Filament\Resources\GoogleAdsCampaignResource\Pages\EditGoogleAdsCampaign;
use App\Models\AppSetting;
use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use App\Models\GoogleAdsKeyword;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class GoogleAdsCampaignKeywordsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_edit_campaign_lists_keywords_and_average_cpc(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());
        $this->connectGoogleAds();

        $account = GoogleAdsAccount::query()->where('customer_id', '123-456-7890')->firstOrFail();
        $campaign = GoogleAdsCampaign::query()->create([
            'google_ads_account_id' => $account->id,
            'external_campaign_id' => '24420639830',
            'name' => 'Ododos (Key) 2/11/2026',
            'status' => 'paused',
            'allocation_percent' => 100,
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.access',
                'expires_in' => 3600,
            ]),
            'https://googleads.googleapis.com/*' => Http::response([
                'results' => [
                    [
                        'adGroup' => ['name' => 'Nhóm 1'],
                        'adGroupCriterion' => [
                            'keyword' => ['text' => 'stone paint', 'matchType' => 'PHRASE'],
                        ],
                        'metrics' => ['averageCpc' => '1250000', 'impressions' => '1250', 'clicks' => '8'],
                        'customer' => ['currencyCode' => 'USD'],
                    ],
                    [
                        'adGroup' => ['name' => 'Nhóm 2'],
                        'adGroupCriterion' => [
                            'keyword' => ['text' => 'royal stone', 'matchType' => 'EXACT'],
                        ],
                        'metrics' => ['averageCpc' => '0', 'clicks' => '0'],
                        'customer' => ['currencyCode' => 'USD'],
                    ],
                ],
            ]),
        ]);

        Livewire::test(EditGoogleAdsCampaign::class, ['record' => $campaign->getKey()])
            ->assertSee('Từ khóa')
            ->assertSee('CPC trung bình')
            ->assertSee('stone paint')
            ->assertSee('Khớp cụm từ')
            ->assertSee('Lượt hiển thị')
            ->assertSee('Lượt nhấp')
            ->assertSee('1.250')
            ->assertSee('$1.25')
            ->assertSee('royal stone')
            ->assertSee('Khớp chính xác')
            ->assertSee('—');

        Http::assertSent(function ($request): bool {
            $query = $request->data()['query'] ?? '';

            return str_contains($request->url(), 'googleAds:search')
                && str_contains($query, 'FROM keyword_view')
                && str_contains($query, 'campaign.id = 24420639830')
                && str_contains($query, 'metrics.average_cpc');
        });
    }

    public function test_edit_campaign_shows_keywords_saved_by_the_script(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        $account = GoogleAdsAccount::query()->where('customer_id', '123-456-7890')->firstOrFail();
        $campaign = GoogleAdsCampaign::query()->create([
            'google_ads_account_id' => $account->id,
            'external_campaign_id' => '24420639830',
            'name' => 'Ododos (Key) 2/11/2026',
            'status' => 'paused',
            'allocation_percent' => 100,
        ]);
        GoogleAdsKeyword::query()->create([
            'google_ads_campaign_id' => $campaign->id,
            'ad_group_name' => 'Nhóm 1',
            'keyword' => 'stone paint',
            'match_type' => 'PHRASE',
            'identity_hash' => GoogleAdsKeyword::identity('Nhóm 1', 'stone paint', 'PHRASE'),
            'average_cpc' => 1.25,
            'currency' => 'USD',
            'clicks' => 8,
            'impressions' => 240,
            'period_from' => '2026-10-13',
            'period_to' => '2026-12-11',
        ]);

        Http::fake();

        Livewire::test(EditGoogleAdsCampaign::class, ['record' => $campaign->getKey()])
            ->assertSee('stone paint')
            ->assertSee('Khớp cụm từ')
            ->assertSee('240')
            ->assertSee('8')
            ->assertSee('$1.25')
            ->assertSee('13/10/2026 – 11/12/2026');

        Http::assertNothingSent();
    }

    public function test_edit_campaign_explains_when_keywords_have_not_been_synced(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        $account = GoogleAdsAccount::query()->where('customer_id', '123-456-7890')->firstOrFail();
        $campaign = GoogleAdsCampaign::query()->create([
            'google_ads_account_id' => $account->id,
            'external_campaign_id' => '24420639830',
            'name' => 'Ododos (Key) 2/11/2026',
            'status' => 'paused',
            'allocation_percent' => 100,
        ]);

        Http::fake();

        Livewire::test(EditGoogleAdsCampaign::class, ['record' => $campaign->getKey()])
            ->assertSee('sao chép script mới')
            ->assertDontSee('Chưa kết nối Google Ads API');

        Http::assertNothingSent();
    }

    private function connectGoogleAds(): void
    {
        AppSetting::current()->update([
            'google_ads_developer_token' => 'dev-token',
            'google_ads_client_id' => 'client-id.apps.googleusercontent.com',
            'google_ads_client_secret' => 'client-secret',
            'google_ads_refresh_token' => 'refresh-token',
            'google_ads_login_customer_id' => '1234567890',
            'google_ads_connected_at' => now(),
        ]);
    }
}
