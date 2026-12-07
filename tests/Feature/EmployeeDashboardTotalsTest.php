<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Payment;
use App\Models\Store;
use App\Models\StoreAssignment;
use App\Models\User;
use App\Services\StoreMetricsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeDashboardTotalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_dashboard_ignores_payments_on_unassigned_stores(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $manager = User::factory()->create(['role' => UserRole::Manager]);
        $this->actingAs($admin);

        $foreign = Store::query()->create(['name' => 'Store cua admin']);
        Payment::query()->create([
            'store_id' => $foreign->id,
            'paid_on' => now()->toDateString(),
            'amount' => 33,
            'currency' => 'USD',
        ]);

        $assigned = Store::query()->create(['name' => 'Store duoc giao']);
        StoreAssignment::query()->create([
            'assignee_user_id' => $manager->id,
            'store_id' => $assigned->id,
            'is_active' => true,
        ]);

        $from = now()->startOfMonth();
        $until = now()->endOfMonth();
        $metrics = app(StoreMetricsService::class);

        $this->actingAs($manager);
        $totals = $metrics->dashboardTotals($from, $until);

        $this->assertSame(0.0, $totals['paid']);
        $this->assertSame(0.0, $totals['unpaid']);
        $this->assertSame(0.0, $totals['estimated_profit']);
        $this->assertSame(1, $totals['stores']);
        $this->assertSame(0.0, $metrics->monthlyTrend(storeIds: null)[now()->format('Y-m')]['payments']);

        $this->actingAs($admin);
        $this->assertSame(33.0, $metrics->dashboardTotals($from, $until)['paid']);
    }
}
