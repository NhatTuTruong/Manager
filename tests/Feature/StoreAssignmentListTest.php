<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\StoreAssignmentResource\Pages\EditStoreAssignment;
use App\Filament\Resources\StoreAssignmentResource\Pages\ListStoreAssignments;
use App\Models\Store;
use App\Models\StoreAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StoreAssignmentListTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_shows_one_row_per_store_with_all_assignees(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $alice = User::factory()->create(['role' => UserRole::Manager, 'name' => 'Alice Manager']);
        $bob = User::factory()->create(['role' => UserRole::Manager, 'name' => 'Bob Manager']);
        $this->actingAs($admin);

        $shared = Store::query()->create(['name' => 'Shared Store']);
        $solo = Store::query()->create(['name' => 'Solo Store']);

        $aliceShared = StoreAssignment::query()->create([
            'assignee_user_id' => $alice->id,
            'store_id' => $shared->id,
            'is_active' => true,
            'assigned_at' => '2026-01-15',
        ]);
        $bobShared = StoreAssignment::query()->create([
            'assignee_user_id' => $bob->id,
            'store_id' => $shared->id,
            'is_active' => true,
        ]);
        $aliceSolo = StoreAssignment::query()->create([
            'assignee_user_id' => $alice->id,
            'store_id' => $solo->id,
            'is_active' => true,
        ]);

        $list = Livewire::test(ListStoreAssignments::class);

        $visible = collect($list->instance()->getTableRecords()->items());
        $this->assertCount(2, $visible);
        $this->assertSame(
            [$aliceShared->id, $aliceSolo->id],
            $visible->pluck('id')->sort()->values()->all(),
        );
        $this->assertFalse($visible->contains(fn (StoreAssignment $row): bool => $row->id === $bobShared->id));

        $list->assertSee('Shared Store')
            ->assertSee('Solo Store')
            ->assertSee('Alice Manager')
            ->assertSee('Bob Manager')
            ->assertSee('Đang phụ trách')
            ->assertSee('15/01/2026');

        $list->filterTable('workspace_employee', $bob->id)
            ->assertCanSeeTableRecords([$aliceShared])
            ->assertCanNotSeeTableRecords([$aliceSolo]);

        $table = $list->instance()->getTable();
        $namesQuery = new \ReflectionMethod($table, 'employeeNamesQuery');
        $namesQuery->setAccessible(true);
        $sql = $namesQuery->invoke($table, $aliceShared)
            ->crossJoin('store_assignments')
            ->where('store_assignments.id', $aliceShared->id)
            ->toSql();

        $this->assertStringContainsString('exists', strtolower($sql));
        $this->assertStringNotContainsString(
            'inner join `store_assignments` as `employee_siblings` on `employee_siblings`.`store_id` = `store_assignments`.`store_id`',
            strtolower($sql),
        );
    }

    public function test_edit_updates_assignees_for_the_store(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $alice = User::factory()->create(['role' => UserRole::Manager]);
        $bob = User::factory()->create(['role' => UserRole::Manager]);
        $this->actingAs($admin);

        $store = Store::query()->create(['name' => 'Edit Store']);
        $assignment = StoreAssignment::query()->create([
            'assignee_user_id' => $alice->id,
            'store_id' => $store->id,
            'is_active' => true,
        ]);

        Livewire::test(EditStoreAssignment::class, ['record' => $assignment->id])
            ->fillForm([
                'assignee_user_ids' => [$bob->id],
                'assigned_at' => now()->toDateString(),
                'is_active' => 1,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($assignment->fresh()->is_active);
        $this->assertTrue(StoreAssignment::query()
            ->where('store_id', $store->id)
            ->where('assignee_user_id', $bob->id)
            ->where('is_active', true)
            ->exists());
    }

    public function test_edit_handed_over_status_deactivates_selected_assignees(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $alice = User::factory()->create(['role' => UserRole::Manager]);
        $bob = User::factory()->create(['role' => UserRole::Manager]);
        $this->actingAs($admin);

        $store = Store::query()->create(['name' => 'Handover Store']);
        $aliceAssignment = StoreAssignment::query()->create([
            'assignee_user_id' => $alice->id,
            'store_id' => $store->id,
            'is_active' => true,
        ]);
        $bobAssignment = StoreAssignment::query()->create([
            'assignee_user_id' => $bob->id,
            'store_id' => $store->id,
            'is_active' => true,
        ]);

        Livewire::test(EditStoreAssignment::class, ['record' => $aliceAssignment->id])
            ->fillForm([
                'assignee_user_ids' => [$alice->id, $bob->id],
                'assigned_at' => now()->toDateString(),
                'is_active' => '0',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($aliceAssignment->fresh()->is_active);
        $this->assertFalse($bobAssignment->fresh()->is_active);
        $this->assertNotNull($aliceAssignment->fresh()->handed_over_at);
        $this->assertFalse(
            StoreAssignment::query()->where('store_id', $store->id)->where('is_active', true)->exists(),
        );

        Livewire::test(ListStoreAssignments::class)
            ->assertSee('Handover Store')
            ->assertSee('Đã bàn giao')
            ->assertCanSeeTableRecords([$aliceAssignment->fresh()]);
    }

    public function test_delete_removes_assignment_history_for_the_store(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $alice = User::factory()->create(['role' => UserRole::Manager]);
        $this->actingAs($admin);

        $store = Store::query()->create(['name' => 'Delete Store']);
        $assignment = StoreAssignment::query()->create([
            'assignee_user_id' => $alice->id,
            'store_id' => $store->id,
            'is_active' => true,
        ]);

        Livewire::test(ListStoreAssignments::class)
            ->callTableAction('delete', $assignment);

        $this->assertDatabaseMissing('store_assignments', ['store_id' => $store->id]);
        $this->assertDatabaseHas('stores', ['id' => $store->id]);
    }
}
