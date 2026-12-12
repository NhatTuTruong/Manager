<?php

namespace Tests\Feature;

use App\Enums\AdCostSource;
use App\Enums\UserRole;
use App\Models\AdCost;
use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use App\Models\Store;
use App\Models\User;
use App\Services\StoreMetricsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SharedAdsCostAggregationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_counts_shared_account_campaign_day_once_but_employees_keep_their_costs(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $first = User::factory()->create(['role' => UserRole::Manager]);
        $second = User::factory()->create(['role' => UserRole::Manager]);
        $this->actingAs($admin);
        $store = Store::query()->create(['name' => 'Ododos']);

        foreach ([$first, $second] as $index => $employee) {
            $this->actingAs($employee);
            $account = GoogleAdsAccount::query()->create([
                'customer_id' => $index === 0 ? '551-687-9649' : '5516879649',
                'name' => 'Shared account',
            ]);
            $campaign = GoogleAdsCampaign::query()->create([
                'google_ads_account_id' => $account->id,
                'external_campaign_id' => '12345',
                'name' => 'Ododos campaign',
                'store_id' => $store->id,
            ]);
            AdCost::query()->create([
                'google_ads_campaign_id' => $campaign->id,
                'store_id' => $store->id,
                'source' => AdCostSource::GoogleAds,
                'period_date' => today(),
                'cost' => 100,
                'currency' => 'USD',
                'clicks' => 10,
            ]);
        }

        $this->actingAs($admin);
        $this->assertSame(2, AdCost::query()->count());
        $metrics = app(StoreMetricsService::class)->forStore($store);
        $this->assertSame(100.0, $metrics['ads_usd']);
        $this->assertSame(10, $metrics['clicks']);

        foreach ([$first, $second] as $employee) {
            $this->actingAs($employee);
            $this->assertSame(100.0, (float) AdCost::query()->withoutDuplicateConnections()->sum('cost_usd'));
        }

        $this->actingAs($admin);
        AdCost::query()->create([
            'store_id' => $store->id,
            'period_date' => today(),
            'cost' => 25,
            'currency' => 'USD',
        ]);
        $this->assertSame(125.0, app(StoreMetricsService::class)->forStore($store)['ads_usd']);
        $bulk = app(StoreMetricsService::class)->forAllStores()->first(fn (array $row): bool => $row['store']->is($store));
        $this->assertSame(125.0, $bulk['ads_usd']);
        $this->assertSame(10, $bulk['clicks']);
    }
}
