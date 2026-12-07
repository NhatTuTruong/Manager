<?php

namespace Tests\Feature;

use App\Enums\AdCostSource;
use App\Models\AdCost;
use App\Models\GoogleAdsCampaign;
use App\Models\Store;
use App\Services\GoogleAdsCsvService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleAdsXlsxImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Store::query()->firstOrCreate(['name' => 'Project Demo']);
    }

    public function test_sample_campaign_xlsx_imports_Project Demo_cost_and_skips_totals(): void
    {
        $path = base_path('docs/Báo cáo chiến dịch.xlsx');
        $this->assertFileExists($path);

        $stats = app(GoogleAdsCsvService::class)->importFromPath($path);

        $this->assertSame(3, $stats['campaigns']);
        $this->assertSame(3, $stats['costs']);
        $this->assertSame(2, $stats['skipped_unmapped']);

        $campaign = GoogleAdsCampaign::query()->where('name', 'Project Demo (Key) 6/11/2026')->first();
        $this->assertNotNull($campaign);
        $this->assertSame('Project Demo', $campaign->store?->name);
        $this->assertSame('enabled', $campaign->status);

        $cost = AdCost::query()->where('google_ads_campaign_id', $campaign->id)->first();
        $this->assertNotNull($cost);
        $this->assertSame(AdCostSource::GoogleAds, $cost->source);
        $this->assertSame('64824.00', $cost->cost);
        $this->assertSame('VND', $cost->currency);
        $this->assertSame(119, $cost->impressions);
        $this->assertSame(14, $cost->clicks);
        $this->assertTrue($cost->period_date->isSameDay('2026-11-11'));
        $this->assertEqualsWithDelta(11.7647, (float) $cost->ctr, 0.001);
        $this->assertEqualsWithDelta(4630.0, (float) $cost->avg_cpc, 0.01);

        $prime = GoogleAdsCampaign::query()->where('name', 'Prime RV (Key) 25/10/2026')->first();
        $this->assertNotNull($prime);
        $this->assertNull($prime->store_id);
        $this->assertNotNull(AdCost::query()->where('google_ads_campaign_id', $prime->id)->whereNull('store_id')->first());
        $this->assertFalse(GoogleAdsCampaign::query()->where('name', 'like', 'Tổng số%')->exists());
    }
}
