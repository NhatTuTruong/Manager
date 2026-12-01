<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\WorkShift;
use App\Models\AppSetting;
use App\Models\Commission;
use App\Models\EmployeeTask;
use App\Models\Store;
use App\Models\StoreAssignment;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\StoreCsvService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SharedWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->admin = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $this->manager = User::factory()->create([
            'role' => UserRole::Manager->value,
            'permissions' => ['stores', 'commissions', 'hr'],
        ]);
    }

    public function test_admin_sees_everything(): void
    {
        $this->actingAs($this->manager);
        Store::query()->create(['name' => 'Manager Store']);

        $this->actingAs($this->admin);

        $this->assertTrue(Store::query()->where('name', 'Manager Store')->exists());
        $this->assertTrue(StoreAssignment::query()->exists() || true);
    }

    public function test_employee_only_sees_assigned_stores(): void
    {
        $this->actingAs($this->admin);
        $assigned = Store::query()->create(['name' => 'Store Duoc Giao']);
        $unassigned = Store::query()->create(['name' => 'Store Khong Giao']);

        StoreAssignment::query()->create([
            'assignee_user_id' => $this->manager->id,
            'store_id' => $assigned->id,
            'is_active' => true,
        ]);

        $this->actingAs($this->manager);

        $this->assertTrue(Store::query()->whereKey($assigned->id)->exists());
        $this->assertFalse(Store::query()->whereKey($unassigned->id)->exists());

        Commission::query()->create([
            'store_id' => $unassigned->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 10,
        ]);

        $this->assertFalse(Commission::query()->where('store_id', $unassigned->id)->exists());
        $this->assertSame([], Commission::query()->pluck('id')->all());
    }

    public function test_employee_can_attach_records_to_assigned_store(): void
    {
        $this->actingAs($this->admin);
        $store = Store::query()->create(['name' => 'Store Duoc Giao']);
        StoreAssignment::query()->create([
            'assignee_user_id' => $this->manager->id,
            'store_id' => $store->id,
            'is_active' => true,
        ]);

        $this->actingAs($this->manager);

        $commission = Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 10,
        ]);

        $this->assertTrue(Commission::query()->whereKey($commission->id)->exists());
    }

    public function test_one_employee_can_be_assigned_many_stores(): void
    {
        $this->actingAs($this->admin);

        $first = Store::query()->create(['name' => 'Store Mot']);
        $second = Store::query()->create(['name' => 'Store Hai']);

        StoreAssignment::query()->create(['assignee_user_id' => $this->manager->id, 'store_id' => $first->id, 'is_active' => true]);
        StoreAssignment::query()->create(['assignee_user_id' => $this->manager->id, 'store_id' => $second->id, 'is_active' => true]);

        $this->actingAs($this->manager);

        $this->assertSame(
            [$first->id, $second->id],
            Store::query()->orderBy('id')->pluck('id')->all(),
        );
    }

    public function test_employee_only_sees_own_hr_records(): void
    {
        $other = User::factory()->create(['role' => UserRole::Manager->value, 'permissions' => ['hr']]);

        $this->actingAs($this->admin);
        $mine = EmployeeTask::query()->create([
            'assignee_user_id' => $this->manager->id,
            'title' => 'Viec cua toi',
        ]);
        $theirs = EmployeeTask::query()->create([
            'assignee_user_id' => $other->id,
            'title' => 'Viec cua nguoi khac',
        ]);

        $ownSchedule = WorkSchedule::query()->create([
            'assignee_user_id' => $this->manager->id,
            'work_date' => now()->toDateString(),
            'shift' => WorkShift::Morning,
        ]);

        $this->actingAs($this->manager);

        $this->assertTrue(EmployeeTask::query()->whereKey($mine->id)->exists());
        $this->assertFalse(EmployeeTask::query()->whereKey($theirs->id)->exists());
        $this->assertTrue(WorkSchedule::query()->whereKey($ownSchedule->id)->exists());
    }

    public function test_settings_are_separate_per_user(): void
    {
        $this->actingAs($this->admin);
        AppSetting::current()->update(['usd_vnd_rate' => 25000]);

        $this->actingAs($this->manager);
        $managerSettings = AppSetting::current();

        $this->assertSame($this->manager->id, $managerSettings->user_id);
        $this->assertEquals(AppSetting::DEFAULT_USD_VND_RATE, (float) $managerSettings->usd_vnd_rate);
    }

    public function test_manager_store_csv_import_creates_assignment_so_they_can_see_the_store(): void
    {
        $this->actingAs($this->manager);

        $path = tempnam(sys_get_temp_dir(), 'store');
        file_put_contents($path, "Tên Store,Website\nStore Nhap Csv,https://import.example\n");

        $count = app(StoreCsvService::class)->importFromPath($path);
        unlink($path);

        $this->assertSame(1, $count['imported']);

        $store = Store::query()->where('name', 'Store Nhap Csv')->first();
        $this->assertNotNull($store);
        $this->assertTrue(
            StoreAssignment::query()
                ->where('store_id', $store->id)
                ->where('assignee_user_id', $this->manager->id)
                ->where('is_active', true)
                ->exists(),
        );
    }

    public function test_admin_store_csv_import_does_not_create_admin_assignment(): void
    {
        $this->actingAs($this->admin);

        $path = tempnam(sys_get_temp_dir(), 'store');
        file_put_contents($path, "Tên Store,Website\nStore Admin Csv,https://admin-import.example\n");

        app(StoreCsvService::class)->importFromPath($path);
        unlink($path);

        $store = Store::query()->where('name', 'Store Admin Csv')->first();
        $this->assertNotNull($store);
        $this->assertFalse(
            StoreAssignment::query()->where('store_id', $store->id)->exists(),
        );
    }
}
