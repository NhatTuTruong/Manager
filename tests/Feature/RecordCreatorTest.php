<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Commission;
use App\Models\Store;
use App\Models\StoreAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecordCreatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_creator_is_distinct_from_store_owner_and_cannot_change_on_edit(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $employee = User::factory()->create(['role' => UserRole::Manager]);
        $this->actingAs($admin);
        $store = Store::query()->create(['name' => 'Assigned store']);
        StoreAssignment::query()->create([
            'store_id' => $store->id,
            'assignee_user_id' => $employee->id,
            'is_active' => true,
        ]);

        $this->actingAs($employee);
        $commission = Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => today(),
            'amount' => 10,
        ]);

        $this->assertSame($employee->id, (int) $commission->fresh()->created_by);
        $this->assertSame($admin->id, (int) $store->fresh()->created_by);

        $this->actingAs($admin);
        $commission->forceFill(['created_by' => $admin->id, 'amount' => 20])->save();

        $this->assertSame($employee->id, (int) $commission->fresh()->created_by);
    }
}
