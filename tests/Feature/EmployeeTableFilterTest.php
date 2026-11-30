<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\EmployeeFilteredTable;
use App\Filament\Resources\CommissionResource\Pages\ListCommissions;
use App\Filament\Resources\StoreResource\Pages\ListStores;
use App\Models\Commission;
use App\Models\Store;
use App\Models\StoreAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EmployeeTableFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_filters_stores_and_commissions_by_active_assignment(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $employee = User::factory()->create(['role' => UserRole::Manager]);
        $this->actingAs($admin);

        $assigned = Store::query()->create(['name' => 'Assigned Store']);
        $other = Store::query()->create(['name' => 'Other Store']);
        $assignment = StoreAssignment::query()->create([
            'assignee_user_id' => $employee->id,
            'store_id' => $assigned->id,
            'is_active' => true,
        ]);
        $commission = Commission::query()->create([
            'store_id' => $assigned->id,
            'occurred_on' => today(),
            'amount' => 10,
        ]);
        $otherCommission = Commission::query()->create([
            'store_id' => $other->id,
            'occurred_on' => today(),
            'amount' => 20,
        ]);

        $stores = Livewire::test(ListStores::class);
        $this->assertInstanceOf(EmployeeFilteredTable::class, $stores->instance()->getTable());
        $stores->filterTable('workspace_employee', $employee->id)
            ->assertCanSeeTableRecords([$assigned])
            ->assertCanNotSeeTableRecords([$other]);

        Livewire::test(ListCommissions::class)
            ->filterTable('workspace_employee', $employee->id)
            ->assertCanSeeTableRecords([$commission])
            ->assertCanNotSeeTableRecords([$otherCommission]);

        $assignment->update(['is_active' => false]);

        Livewire::test(ListStores::class)
            ->filterTable('workspace_employee', $employee->id)
            ->assertCanNotSeeTableRecords([$assigned, $other]);
    }

    public function test_employee_does_not_see_admin_filter(): void
    {
        $employee = User::factory()->create([
            'role' => UserRole::Manager,
            'permissions' => ['stores'],
        ]);
        $this->actingAs($employee);

        $table = Livewire::test(ListStores::class)->instance()->getTable();

        $this->assertNull($table->getFilter('workspace_employee'));
    }
}
