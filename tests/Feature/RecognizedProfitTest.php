<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Enums\UserRole;
use App\Filament\Pages\Reports;
use App\Filament\Resources\StoreResource\Pages\EditStore;
use App\Models\AdCost;
use App\Models\Commission;
use App\Models\Store;
use App\Models\User;
use App\Services\StoreMetricsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RecognizedProfitTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_and_store_edit_use_approved_and_paid_commissions_for_estimated_profit(): void
    {
        $this->actingAs(User::factory()->create([
            'role' => UserRole::Admin,
        ]));

        $store = Store::query()->create(['name' => 'Recognized Profit Store']);
        $today = now()->toDateString();

        AdCost::query()->create([
            'store_id' => $store->id,
            'period_date' => $today,
            'cost' => 25,
            'currency' => 'USD',
        ]);

        foreach ([
            [80, CommissionStatus::Pending],
            [30, CommissionStatus::Processing],
            [50, CommissionStatus::Approved],
            [20, CommissionStatus::Paid],
        ] as [$amount, $status]) {
            Commission::query()->create([
                'store_id' => $store->id,
                'occurred_on' => $today,
                'amount' => $amount,
                'currency' => 'USD',
                'status' => $status,
            ]);
        }

        Livewire::test(EditStore::class, ['record' => $store->getRouteKey()])
            ->assertOk()
            ->assertSee('$180.00')
            ->assertSee('$45.00')
            ->assertDontSee('$155.00');

        Livewire::test(Reports::class)
            ->assertOk()
            ->assertSee('$180.00')
            ->assertSee('$45.00')
            ->assertSee('180%')
            ->assertDontSee('$155.00');
    }

    public function test_dashboard_estimated_profit_uses_approved_and_paid_commissions(): void
    {
        $this->actingAs(User::factory()->create([
            'role' => UserRole::Admin,
        ]));

        $store = Store::query()->create(['name' => 'Dashboard Profit Store']);
        $today = now()->toDateString();

        AdCost::query()->create([
            'store_id' => $store->id,
            'period_date' => $today,
            'cost' => 25,
            'currency' => 'USD',
        ]);

        foreach ([
            [80, CommissionStatus::Pending],
            [30, CommissionStatus::Processing],
            [50, CommissionStatus::Approved],
            [20, CommissionStatus::Paid],
        ] as [$amount, $status]) {
            Commission::query()->create([
                'store_id' => $store->id,
                'occurred_on' => $today,
                'amount' => $amount,
                'currency' => 'USD',
                'status' => $status,
            ]);
        }

        $metrics = app(StoreMetricsService::class);
        $totals = $metrics->dashboardTotals(now()->startOfMonth(), now()->endOfMonth());

        $this->assertSame(180.0, $totals['commissions']);
        $this->assertSame(45.0, $totals['estimated_profit']);

        $profit = $metrics->performanceTrend(now()->startOfDay(), now()->endOfDay())[$today]['profit'];
        $this->assertSame(45.0, $profit);
    }
}
