<?php

namespace Tests\Feature;

use App\Enums\AdCostSource;
use App\Models\AdCost;
use App\Models\GoogleAdsCampaign;
use App\Models\Store;
use App\Services\GoogleAdsCsvService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleAdsCsvImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Store::query()->firstOrCreate(['name' => 'Project Demo']);
        Store::query()->firstOrCreate(['name' => 'AwinHome']);
    }

    public function test_import_upserts_campaigns_and_costs_and_auto_maps_store(): void
    {
        $path = $this->tempCsv(<<<'CSV'
Campaign report
Nov 1, 2026 - Nov 7, 2026
Campaign,Campaign ID,Day,Cost,Impressions,Clicks,Conversions,Conv. value,Currency code,Customer ID
Project Demo Search,900001,2026-11-01,40.50,1000,50,2,80.00,USD,123-456-7890
AwinHome Brand,900002,2026-11-01,12.00,200,10,1,20.00,USD,123-456-7890
Unknown Brand,900003,2026-11-01,8.00,80,4,0,0,USD,123-456-7890
Total,--,2026-11-01,60.50,1280,64,3,100.00,USD,123-456-7890
CSV);

        $stats = app(GoogleAdsCsvService::class)->importFromPath($path);

        $this->assertSame(3, $stats['campaigns']);
        $this->assertSame(3, $stats['costs']);
        $this->assertSame(1, $stats['skipped_unmapped']);

        $Project Demo = GoogleAdsCampaign::query()->where('external_campaign_id', '900001')->first();
        $this->assertNotNull($Project Demo);
        $this->assertSame('Project Demo', $Project Demo->store?->name);

        $cost = AdCost::query()->where('google_ads_campaign_id', $Project Demo->id)->first();
        $this->assertNotNull($cost);
        $this->assertSame(AdCostSource::GoogleAds, $cost->source);
        $this->assertSame('40.50', $cost->cost);
        $this->assertSame(50, $cost->clicks);
        $this->assertEqualsWithDelta(0.81, (float) $cost->avg_cpc, 0.0001);

        $this->assertTrue(Store::query()->where('name', 'AwinHome')->value('has_running_ads'));
        $this->assertNull(GoogleAdsCampaign::query()->where('external_campaign_id', '900003')->value('store_id'));
        $unmappedCost = AdCost::query()->whereHas('campaign', fn ($query) => $query->where('external_campaign_id', '900003'))->first();
        $this->assertNotNull($unmappedCost);
        $this->assertNull($unmappedCost->store_id);
    }

    public function test_reimport_updates_existing_cost_for_same_campaign_and_day(): void
    {
        $csv = app(GoogleAdsCsvService::class);
        $first = $this->tempCsv("Campaign,Campaign ID,Day,Cost,Clicks\nProject Demo Search,900001,2026-11-01,10,5\n");
        $csv->importFromPath($first);

        $second = $this->tempCsv("Campaign,Campaign ID,Day,Cost,Clicks\nProject Demo Search,900001,2026-11-01,25,20\n");
        $csv->importFromPath($second);

        $this->assertSame(1, AdCost::query()->where('google_ads_campaign_id', GoogleAdsCampaign::query()->where('external_campaign_id', '900001')->value('id'))->count());
        $this->assertSame('25.00', AdCost::query()->whereHas('campaign', fn ($query) => $query->where('external_campaign_id', '900001'))->value('cost'));
    }

    public function test_vietnamese_headers_are_accepted(): void
    {
        $path = $this->tempCsv("Chiến dịch,Mã chiến dịch,Ngày,Chi phí,Số lần hiển thị,Số lần nhấp\nProject Demo Brand,900010,01/11/2026,15,500,25\n");

        $stats = app(GoogleAdsCsvService::class)->importFromPath($path);

        $this->assertSame(1, $stats['costs']);
        $this->assertSame('15.00', AdCost::query()->whereHas('campaign', fn ($query) => $query->where('external_campaign_id', '900010'))->value('cost'));
    }

    public function test_auto_match_can_be_disabled(): void
    {
        $path = $this->tempCsv("Campaign,Campaign ID,Day,Cost\nProject Demo Search,900020,2026-11-02,9\n");

        $stats = app(GoogleAdsCsvService::class)->importFromPath($path, autoMatchStore: false);

        $this->assertSame(1, $stats['costs']);
        $this->assertSame(1, $stats['skipped_unmapped']);
        $this->assertNull(GoogleAdsCampaign::query()->where('external_campaign_id', '900020')->value('store_id'));
        $this->assertNull(AdCost::query()->whereHas('campaign', fn ($query) => $query->where('external_campaign_id', '900020'))->value('store_id'));
    }

    public function test_import_stores_campaign_daily_budget(): void
    {
        $path = $this->tempCsv(<<<'CSV'
Campaign,Campaign ID,Day,Cost,Budget,Currency code,Customer ID
Project Demo Search,900040,2026-11-01,10,75.5,USD,123-456-7890
CSV);

        app(GoogleAdsCsvService::class)->importFromPath($path);

        $this->assertEquals(75.5, (float) GoogleAdsCampaign::query()->where('external_campaign_id', '900040')->value('budget_usd'));
    }

    private function tempCsv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ads');
        file_put_contents($path, $contents);

        return $path;
    }
}
