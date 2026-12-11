<?php

namespace Tests\Feature;

use App\Enums\AdCostSource;
use App\Models\AdCost;
use App\Models\AppSetting;
use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use App\Models\Store;
use App\Models\User;
use App\Services\AdCostArchiveService;
use App\Services\GoogleAdsCampaignWriter;
use App\Support\GoogleAdsScript;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GoogleAdsScriptIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-script-secret-1234567890';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Store::query()->firstOrCreate(['name' => 'SIHOO']);
        AppSetting::current()->update(['google_ads_script_secret' => self::SECRET]);
    }

    public function test_ingest_rejects_missing_or_wrong_secret(): void
    {
        $this->postJson('/api/ads/ingest', $this->payload())->assertUnauthorized();

        $this->postJson('/api/ads/ingest', $this->payload(), ['X-Api-Secret' => 'wrong'])->assertUnauthorized();

        $this->assertDatabaseMissing('google_ads_campaigns', ['external_campaign_id' => '998877']);
    }

    public function test_ingest_rejects_requests_when_no_secret_is_configured(): void
    {
        AppSetting::current()->update(['google_ads_script_secret' => null]);

        $this->postJson('/api/ads/ingest', $this->payload(), ['X-Api-Secret' => ''])->assertUnauthorized();
    }

    public function test_ingest_saves_campaign_cost_and_updates_on_repeat(): void
    {
        GoogleAdsAccount::query()->where('customer_id', '123-456-7890')->update(['auto_sync_enabled' => true]);

        $this->postJson('/api/ads/ingest', $this->payload(), ['X-Api-Secret' => self::SECRET])
            ->assertOk()
            ->assertJson(['ok' => true, 'saved' => 2, 'skipped_unmapped' => 1, 'skipped_invalid' => 0]);

        $campaign = GoogleAdsCampaign::query()->where('external_campaign_id', '998877')->firstOrFail();
        $account = GoogleAdsAccount::query()->where('customer_id', '123-456-7890')->firstOrFail();

        $this->assertSame($account->id, $campaign->google_ads_account_id);
        $this->assertSame('SIHOO', $campaign->store->name);
        $this->assertEquals(50.0, (float) $campaign->budget_usd);
        $this->assertNotNull($account->fresh()->last_synced_at);

        $unmapped = GoogleAdsCampaign::query()->where('external_campaign_id', '112233')->firstOrFail();
        $this->assertNull($unmapped->store_id);
        $this->assertNotNull(AdCost::query()->where('google_ads_campaign_id', $unmapped->id)->first());

        $cost = AdCost::query()->where('google_ads_campaign_id', $campaign->id)->sole();
        $this->assertSame(AdCostSource::GoogleAds, $cost->source);
        $this->assertEquals(12.35, (float) $cost->cost);
        $this->assertSame(40, (int) $cost->clicks);

        $this->postJson('/api/ads/ingest', $this->payload(costMicros: 20_000_000), ['X-Api-Secret' => self::SECRET])->assertOk();

        $costs = AdCost::query()->where('google_ads_campaign_id', $campaign->id)->get();
        $this->assertCount(1, $costs);
        $this->assertEquals(20.0, (float) $costs->first()->cost);

        $account->update(['auto_sync_enabled' => false, 'last_synced_at' => now()->subDay()]);
        $lastSyncedAt = $account->fresh()->last_synced_at;
        $blockedPayload = $this->payload(costMicros: 30_000_000);
        $blockedPayload['campaigns'] = [['id' => '776655', 'name' => 'SIHOO New', 'status' => 'ENABLED']];

        $this->postJson('/api/ads/ingest', $blockedPayload, ['X-Api-Secret' => self::SECRET])
            ->assertOk()
            ->assertJson(['ignored_disabled' => true, 'campaigns_received' => 0, 'saved' => 0]);

        $this->assertEquals(20.0, (float) $cost->fresh()->cost);
        $this->assertEquals($lastSyncedAt, $account->fresh()->last_synced_at);
        $this->assertDatabaseMissing('google_ads_campaigns', ['google_ads_account_id' => $account->id, 'external_campaign_id' => '776655']);
    }

    public function test_ingest_registers_unknown_account_without_importing_data(): void
    {
        $this->postJson('/api/ads/ingest', [...$this->payload(), 'customer_id' => '5554443333', 'account_name' => 'Client mới'], ['X-Api-Secret' => self::SECRET])
            ->assertOk()
            ->assertJson(['account' => '555-444-3333', 'ignored_disabled' => true, 'saved' => 0]);

        $this->assertDatabaseHas('google_ads_accounts', [
            'customer_id' => '555-444-3333',
            'name' => 'Client mới',
            'is_active' => true,
            'auto_sync_enabled' => false,
            'last_synced_at' => null,
        ]);
    }

    public function test_ingest_keeps_more_than_ten_campaigns_including_ones_without_stats(): void
    {
        $campaigns = collect(range(1, 25))->map(fn (int $index): array => [
            'id' => (string) (700000 + $index),
            'name' => "SIHOO Campaign {$index}",
            'status' => $index > 20 ? 'PAUSED' : 'ENABLED',
        ]);
        $rows = $campaigns->take(15)->map(fn (array $campaign): array => [
            'campaign' => $campaign,
            'segments' => ['date' => now()->toDateString()],
            'metrics' => ['costMicros' => 1_000_000, 'clicks' => 1, 'impressions' => 10],
        ]);

        GoogleAdsAccount::query()->create([
            'customer_id' => '555-444-3333',
            'name' => 'Nhiều chiến dịch',
            'is_active' => true,
            'auto_sync_enabled' => true,
        ])->forceFill(['user_id' => $this->admin()->id])->save();

        $this->postJson('/api/ads/ingest', [
            'customer_id' => '5554443333',
            'account_name' => 'Nhiều chiến dịch',
            'currency' => 'USD',
            'campaigns' => $campaigns->all(),
            'rows' => $rows->all(),
        ], ['X-Api-Secret' => self::SECRET])
            ->assertOk()
            ->assertJson(['campaigns_received' => 25, 'campaigns_total' => 25, 'saved' => 15]);

        $account = GoogleAdsAccount::query()->where('customer_id', '555-444-3333')->firstOrFail();

        $this->assertSame(25, $account->campaigns()->count());
        $this->assertSame(15, AdCost::query()->whereIn('google_ads_campaign_id', $account->campaigns()->select('id'))->count());
    }

    public function test_campaign_name_matching_ignores_case_accents_and_separators(): void
    {
        $stores = collect([
            new Store(['name' => 'Pet Passion']),
            new Store(['name' => 'Pet']),
        ]);

        $matched = app(GoogleAdsCampaignWriter::class)->matchStore('US | PET-PASSION | Search', $stores);

        $this->assertSame('Pet Passion', $matched?->name);
        $this->assertNull(app(GoogleAdsCampaignWriter::class)->matchStore('Competitor', $stores));
    }

    public function test_campaign_catalog_can_be_sent_in_multiple_requests(): void
    {
        $script = GoogleAdsScript::render('/ingest', 'secret');
        $this->assertStringContainsString('campaigns.slice(i, i + CAMPAIGN_CHUNK)', $script);
        $this->assertStringContainsString('campaign_budget.amount_micros', $script);
        $this->assertStringContainsString('FROM keyword_view', $script);
        $this->assertStringContainsString('metrics.average_cpc', $script);
        $this->assertStringContainsString('KEYWORDS_PERFORMANCE_REPORT', $script);
        $this->assertStringContainsString('Impressions', $script);
    }

    public function test_ingest_saves_keyword_average_cpc_and_replaces_the_previous_list(): void
    {
        GoogleAdsAccount::query()->where('customer_id', '123-456-7890')->update(['auto_sync_enabled' => true]);
        $headers = ['X-Api-Secret' => self::SECRET];
        $payload = $this->payload();
        $payload['reset_keywords'] = true;
        $payload['period_from'] = '2026-10-13';
        $payload['period_to'] = '2026-12-11';
        $payload['keywords'] = [
            [
                'campaignId' => '998877',
                'adGroup' => 'Nhóm 1',
                'text' => 'sihoo chair',
                'matchType' => 'PHRASE',
                'averageCpcMicros' => 1_250_000,
                'impressions' => 1_250,
                'clicks' => 8,
            ],
            [
                'campaignId' => '998877',
                'adGroup' => 'Nhóm 1',
                'text' => 'old keyword',
                'matchType' => 'BROAD',
                'averageCpcMicros' => 500_000,
                'clicks' => 2,
            ],
        ];

        $this->postJson('/api/ads/ingest', $payload, $headers)
            ->assertOk()
            ->assertJson(['keywords_saved' => 2]);

        $campaign = GoogleAdsCampaign::query()->where('external_campaign_id', '998877')->firstOrFail();
        $this->assertSame(2, $campaign->keywords()->count());
        $this->assertEquals(1.25, (float) $campaign->keywords()->where('keyword', 'sihoo chair')->firstOrFail()->average_cpc);
        $this->assertSame(1250, (int) $campaign->keywords()->where('keyword', 'sihoo chair')->firstOrFail()->impressions);
        $this->assertSame(8, (int) $campaign->keywords()->where('keyword', 'sihoo chair')->firstOrFail()->clicks);

        $payload['keywords'] = [[
            'campaignId' => '998877',
            'adGroup' => 'Nhóm 1',
            'text' => 'sihoo chair',
            'matchType' => 'PHRASE',
            'averageCpcMicros' => 2_000_000,
            'clicks' => 3,
        ]];

        $this->postJson('/api/ads/ingest', $payload, $headers)
            ->assertOk()
            ->assertJson(['keywords_saved' => 1]);

        $this->assertSame(1, $campaign->keywords()->count());
        $this->assertEquals(2.0, (float) $campaign->keywords()->firstOrFail()->average_cpc);
    }

    public function test_cost_history_and_monthly_snapshots_survive_resync(): void
    {
        GoogleAdsAccount::query()->where('customer_id', '123-456-7890')->update(['auto_sync_enabled' => true]);
        $monthEnd = now()->startOfMonth()->subDay();
        $month = $monthEnd->format('Y-m');
        $payload = $this->payload(costMicros: 10_000_000);
        $payload['rows'] = [$payload['rows'][0]];
        $payload['rows'][0]['segments']['date'] = $monthEnd->toDateString();
        $headers = ['X-Api-Secret' => self::SECRET];
        $archive = app(AdCostArchiveService::class);
        $snapshots = DB::table('ad_cost_archives')->where('month', $month);

        $this->postJson('/api/ads/ingest', $payload, $headers)->assertOk()->assertJson(['saved' => 1]);
        $this->postJson('/api/ads/ingest', $payload, $headers)->assertOk();
        $this->assertSame(0, (clone $snapshots)->whereNull('version')->count());

        $campaign = GoogleAdsCampaign::query()->where('external_campaign_id', '998877')->firstOrFail();
        $cost = $campaign->adCosts()->sole();
        $payload['rows'][0]['metrics']['costMicros'] = 15_000_000;
        $this->postJson('/api/ads/ingest', $payload, $headers)->assertOk();
        $previous = json_decode((clone $snapshots)->whereNull('version')->sole()->data, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(10.0, (float) $previous['cost_usd']);

        $payload['rows'][0]['metrics']['costMicros'] = 0;
        $this->postJson('/api/ads/ingest', $payload, $headers)->assertOk()->assertJson(['skipped_zero_cost' => 1]);
        $this->assertSame(15.0, (float) $cost->fresh()->cost);

        Tenancy::runAs($this->admin(), fn () => $archive->close($month));
        $payload['rows'][0]['metrics']['costMicros'] = 20_000_000;
        $this->postJson('/api/ads/ingest', $payload, $headers)->assertOk()->assertJson(['skipped_closed' => 1]);
        $this->assertSame(15.0, (float) $cost->fresh()->cost);

        try {
            $cost->delete();
            $this->fail('A closed cost must not be deletable.');
        } catch (ValidationException) {
            $this->assertModelExists($cost);
        }

        Tenancy::runAs($this->admin(), fn () => $archive->reopen($month));
        $this->postJson('/api/ads/ingest', $payload, $headers)->assertOk()->assertJson(['saved' => 1]);
        Tenancy::runAs($this->admin(), fn () => $archive->close($month));

        foreach ([1 => 15.0, 2 => 20.0] as $version => $amount) {
            $entry = (clone $snapshots)->where('version', $version)->get()->first(function ($entry) use ($cost): bool {
                return (int) json_decode($entry->data, true, flags: JSON_THROW_ON_ERROR)['id'] === $cost->id;
            });
            $this->assertNotNull($entry);
            $data = json_decode($entry->data, true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame($amount, (float) $data['cost_usd']);
            $this->assertSame('998877', (string) $data['external_campaign_id']);
        }
    }

    public function test_connection_page_shows_endpoint_and_script(): void
    {
        $user = $this->admin();

        $response = $this->actingAs($user)->get('/google-ads-connection');
        $response->assertOk();
        $content = $response->getContent();
        $endpoint = route('api.ads.ingest');

        $this->assertTrue(
            str_contains($content, $endpoint) || str_contains($content, str_replace('/', '\\/', $endpoint)),
            'Trang kết nối phải chứa endpoint nhận script.',
        );
        $response->assertSee('AdsApp.search', false);
        $response->assertSee('X-Api-Secret', false);
    }

    public function test_ingest_uses_shared_workspace_regardless_of_secret_owner(): void
    {
        $other = User::factory()->create();
        Tenancy::runAs($other, function (): void {
            AppSetting::current()->update(['google_ads_script_secret' => 'other-user-secret-0987654321']);
        });

        $this->postJson('/api/ads/ingest', $this->payload(), ['X-Api-Secret' => 'other-user-secret-0987654321'])
            ->assertOk()
            ->assertJson(['account' => '123-456-7890', 'ignored_disabled' => true, 'saved' => 0]);

        // Workspace chung: không tách tài khoản Ads theo user nữa, dùng lại tài khoản chung.
        $this->assertSame(1, GoogleAdsAccount::withoutGlobalScopes()->where('customer_id', '123-456-7890')->count());
        $this->assertDatabaseMissing('google_ads_campaigns', ['external_campaign_id' => '998877']);
    }

    private function admin(): User
    {
        return User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
    }

    /**
     * @return array{customer_id: string, account_name: string, currency: string, rows: list<array<string, mixed>>}
     */
    private function payload(int $costMicros = 12_345_678): array
    {
        return [
            'customer_id' => '123-456-7890',
            'account_name' => 'AFF Account',
            'currency' => 'USD',
            'rows' => [
                [
                    'campaign' => ['id' => '998877', 'name' => 'US | SIHOO | Search', 'status' => 'ENABLED', 'budgetMicros' => 50_000_000],
                    'segments' => ['date' => now()->toDateString()],
                    'metrics' => ['impressions' => 1000, 'clicks' => 40, 'costMicros' => $costMicros, 'conversions' => 2, 'conversionsValue' => 150],
                ],
                [
                    'campaign' => ['id' => '112233', 'name' => 'Brand không khớp', 'status' => 'PAUSED'],
                    'segments' => ['date' => now()->toDateString()],
                    'metrics' => ['costMicros' => 1_000_000],
                ],
            ],
        ];
    }
}
