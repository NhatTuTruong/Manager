<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Enums\UserRole;
use App\Models\Commission;
use App\Models\Payment;
use App\Models\Store;
use App\Models\User;
use App\Services\StoreMetricsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StoreMetricsAggregateTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_store_metrics_match_a_single_store_without_a_query_per_store(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $today = now()->toDateString();
        $first = Store::query()->create(['name' => 'Bulk One']);
        $second = Store::query()->create(['name' => 'Bulk Two']);
        Store::query()->create(['name' => 'Bulk Empty']);

        Commission::query()->create([
            'store_id' => $first->id,
            'occurred_on' => $today,
            'amount' => 40,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
        ]);
        Commission::query()->create([
            'store_id' => $first->id,
            'occurred_on' => $today,
            'amount' => 10,
            'currency' => 'USD',
            'status' => CommissionStatus::Rejected,
        ]);
        Payment::query()->create([
            'store_id' => $first->id,
            'paid_on' => $today,
            'amount' => 15,
            'currency' => 'USD',
        ]);
        Commission::query()->create([
            'store_id' => $second->id,
            'occurred_on' => now()->subMonths(2)->toDateString(),
            'amount' => 80,
            'currency' => 'USD',
            'status' => CommissionStatus::Pending,
        ]);

        $service = app(StoreMetricsService::class);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = $service->forAllStores(from: now()->subMonth(), to: now());
        $this->assertLessThan(8, count(DB::getQueryLog()));

        $row = $rows->first(fn (array $item): bool => $item['store']->is($first));
        $single = $service->forStore($first, now()->subMonth(), now());

        $this->assertNotNull($row);
        $this->assertEquals($single['commissions_usd'], $row['commissions_usd']);
        $this->assertEquals($single['payments_usd'], $row['payments_usd']);
        $this->assertEquals($single['estimated_profit'], $row['estimated_profit']);
        $this->assertSame(40.0, $row['commissions_usd']);
        $this->assertSame(0.0, $rows->first(fn (array $item): bool => $item['store']->is($second))['commissions_usd']);
    }
}
