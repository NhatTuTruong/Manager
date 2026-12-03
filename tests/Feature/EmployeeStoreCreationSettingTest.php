<?php

namespace Tests\Feature;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Filament\Pages\Settings;
use App\Filament\Resources\StoreResource;
use App\Filament\Resources\StoreResource\Pages\ListStores;
use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EmployeeStoreCreationSettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_managers_can_create_stores_by_default(): void
    {
        $manager = $this->manager();
        $this->actingAs($manager);

        $this->assertTrue(StoreResource::canCreate());
        $this->get(StoreResource::getUrl('create'))->assertOk();

        Livewire::test(ListStores::class)
            ->assertActionVisible('create')
            ->assertActionVisible('import');
    }

    public function test_managers_cannot_create_stores_when_setting_is_disabled(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $manager = $this->manager();

        $this->actingAs($admin);
        AppSetting::current();
        $this->actingAs($manager);
        AppSetting::current();

        AppSetting::withoutGlobalScopes()->update(['employees_can_create_stores' => false]);

        $this->actingAs($manager);
        $this->assertFalse(StoreResource::canCreate());
        $this->get(StoreResource::getUrl('create'))->assertForbidden();
        Livewire::test(ListStores::class)
            ->assertActionHidden('create')
            ->assertActionHidden('import');

        $this->actingAs($admin);
        $this->assertTrue(StoreResource::canCreate());
        $this->get(StoreResource::getUrl('create'))->assertOk();
        Livewire::test(ListStores::class)
            ->assertActionVisible('create')
            ->assertActionVisible('import');
    }

    public function test_viewers_cannot_create_stores(): void
    {
        $viewer = User::factory()->create([
            'role' => UserRole::Viewer,
            'permissions' => [UserPermission::Stores->value],
        ]);
        $this->actingAs($viewer);

        $this->assertFalse(StoreResource::canCreate());
        $this->get(StoreResource::getUrl('create'))->assertForbidden();
        Livewire::test(ListStores::class)
            ->assertActionHidden('create')
            ->assertActionHidden('import');
    }

    public function test_admin_can_toggle_employee_store_creation_for_all_settings_rows(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $manager = $this->manager();

        $this->actingAs($admin);
        AppSetting::current();
        $this->actingAs($manager);
        AppSetting::current();

        $this->actingAs($admin);
        Livewire::test(Settings::class)
            ->assertSee('Cho phép nhân viên tạo Store')
            ->set('data.employees_can_create_stores', false)
            ->call('save')
            ->assertHasNoFormErrors();

        $flags = AppSetting::withoutGlobalScopes()->pluck('employees_can_create_stores');
        $this->assertTrue($flags->isNotEmpty());
        $this->assertTrue($flags->every(fn (mixed $value): bool => (bool) $value === false));

        $this->actingAs($manager);
        $this->assertFalse(AppSetting::employeesCanCreateStores());
        $this->assertFalse(StoreResource::canCreate());
    }

    public function test_managers_cannot_change_employee_store_creation_setting(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $manager = User::factory()->create([
            'role' => UserRole::Manager,
            'permissions' => [
                UserPermission::Stores->value,
                UserPermission::Settings->value,
            ],
        ]);

        $this->actingAs($admin);
        AppSetting::current();
        $this->actingAs($manager);
        AppSetting::current();
        AppSetting::withoutGlobalScopes()->update(['employees_can_create_stores' => true]);

        $this->actingAs($manager);
        Livewire::test(Settings::class)
            ->assertDontSee('Cho phép nhân viên tạo Store')
            ->set('data.employees_can_create_stores', false)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(AppSetting::employeesCanCreateStores());
        $this->assertTrue(StoreResource::canCreate());
    }

    private function manager(): User
    {
        return User::factory()->create([
            'role' => UserRole::Manager,
            'permissions' => [UserPermission::Stores->value],
        ]);
    }
}
