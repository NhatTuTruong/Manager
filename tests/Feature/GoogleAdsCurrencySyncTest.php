<?php

namespace Tests\Feature;

use App\Enums\AdCostSource;
use App\Filament\Pages\Settings;
use App\Models\AdCost;
use App\Models\AppSetting;
use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use App\Models\Store;
use App\Models\User;
use App\Services\AdCostArchiveService;
use App\Services\GoogleAdsCampaignWriter;
use App\Services\StoreMetricsService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GoogleAdsCurrencySyncTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-script-secret-1234567890';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());
        Store::query()->firstOrCreate(['name' => 'SIHOO']);
        AppSetting::current()->update(['google_ads_script_secret' => self::SECRET]);
    }

    public function test_missing_rate_keeps_original_amount_and_warns(): void
    {
        $store = Store::query()->where('name', 'SIHOO')->firstOrFail();
        $before = app(StoreMetricsService::class)->forStore($store)['ads_usd'];
        GoogleAdsAccount::query()->where('customer_id', '123-456-7890')->update(['auto_sync_enabled' => true]);

        $this->postJson('/api/ads/ingest', [
            'customer_id' => '123-456-7890',
            'currency' => 'AUD',
            'rows' => [[
                'campaign' => ['id' => '441100', 'name' => 'SIHOO Search', 'status' => 'ENABLED', 'budgetMicros' => 20_000_000],
                'segments' => ['date' => now()->toDateString()],
                'metrics' => ['costMicros' => 10_000_000, 'conversionsValue' => 4, 'clicks' => 2, 'impressions' => 10],
            ]],
        ], ['X-Api-Secret' => self::SECRET])->assertOk();

        $cost = AdCost::query()->whereHas('campaign', fn ($query) => $query->where('external_campaign_id', '441100'))->firstOrFail();

        $this->assertSame('AUD', $cost->currency);
        $this->assertEquals(10.0, (float) $cost->cost);
        $this->assertNull($cost->cost_usd);
        $this->assertNull($cost->conversion_value_usd);
        $this->assertEquals(20.0, (float) $cost->campaign->budget_amount);
        $this->assertSame('AUD', $cost->campaign->budget_currency);
        $this->assertNull($cost->campaign->budget_usd);
        $this->assertStringContainsString('AUD', (string) GoogleAdsAccount::query()->where('customer_id', '123-456-7890')->value('last_sync_error'));
        $this->assertEquals($before, app(StoreMetricsService::class)->forStore($store)['ads_usd']);
    }

    public function test_saving_a_rate_recalculates_open_costs_and_leaves_closed_months(): void
    {
        $store = Store::query()->where('name', 'SIHOO')->firstOrFail();
        $account = GoogleAdsAccount::query()->where('customer_id', '123-456-7890')->firstOrFail();
        $campaign = GoogleAdsCampaign::query()->create([
            'google_ads_account_id' => $account->id,
            'store_id' => $store->id,
            'external_campaign_id' => '550011',
            'name' => 'SIHOO EUR',
            'status' => 'enabled',
            'budget_amount' => 10,
            'budget_currency' => 'EUR',
            'budget_usd' => 10.80,
        ]);
        $closed = AdCost::query()->create([
            'store_id' => $store->id,
            'google_ads_campaign_id' => $campaign->id,
            'period_date' => now()->startOfMonth()->subDay()->toDateString(),
            'source' => AdCostSource::GoogleAds,
            'cost' => 10,
            'currency' => 'EUR',
            'conversion_value' => 0,
        ]);
        $open = AdCost::query()->create([
            'store_id' => $store->id,
            'google_ads_campaign_id' => $campaign->id,
            'period_date' => now()->toDateString(),
            'source' => AdCostSource::GoogleAds,
            'cost' => 10,
            'currency' => 'EUR',
            'conversion_value' => 5,
        ]);

        $this->assertEqualsWithDelta(10.8, (float) $closed->cost_usd, 0.001);
        $this->assertEqualsWithDelta(5.4, (float) $open->conversion_value_usd, 0.001);

        Tenancy::runAs($this->admin(), fn () => app(AdCostArchiveService::class)->close($closed->period_month));

        Livewire::test(Settings::class)
            ->set('data.currency_usd_rates.EUR', '2')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEqualsWithDelta(10.8, (float) $closed->fresh()->cost_usd, 0.001);
        $this->assertEqualsWithDelta(20.0, (float) $open->fresh()->cost_usd, 0.001);
        $this->assertEqualsWithDelta(10.0, (float) $open->fresh()->conversion_value_usd, 0.001);
        $this->assertEqualsWithDelta(20.0, (float) $campaign->fresh()->budget_usd, 0.001);
    }

    public function test_linking_a_store_pulls_saved_costs_into_reports(): void
    {
        $account = GoogleAdsAccount::query()->where('customer_id', '123-456-7890')->firstOrFail();
        $store = Store::query()->create(['name' => 'Cua hang moi']);
        $writer = app(GoogleAdsCampaignWriter::class);
        $outcome = $writer->writeRow($account, [
            'campaign' => ['id' => '660022', 'name' => 'Khong khop ten', 'status' => 'ENABLED'],
            'segments' => ['date' => now()->toDateString()],
            'metrics' => ['costMicros' => 5_000_000, 'conversionsValue' => 8],
        ], 'USD', $writer->stores());

        $this->assertSame('saved_unmapped', $outcome);

        $campaign = GoogleAdsCampaign::query()->where('external_campaign_id', '660022')->firstOrFail();
        $cost = $campaign->adCosts()->firstOrFail();

        $this->assertNull($cost->store_id);
        $this->assertEquals(5.0, (float) $cost->cost_usd);
        $this->assertEquals(8.0, (float) $cost->conversion_value_usd);
        $this->assertEquals(0.0, app(StoreMetricsService::class)->forStore($store)['ads_usd']);

        $campaign->update(['store_id' => $store->id]);

        $this->assertSame($store->id, $cost->fresh()->store_id);
        $this->assertEquals(5.0, app(StoreMetricsService::class)->forStore($store->fresh())['ads_usd']);
        $this->assertTrue($store->fresh()->has_running_ads);
    }

    private function admin(): User
    {
        return User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
    }
}
