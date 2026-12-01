<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\Settings;
use App\Filament\Resources\StoreResource\Pages\ListStores;
use App\Models\AppSetting;
use App\Models\Store;
use App\Models\StoreAssignment;
use App\Models\User;
use App\Support\TableUserDisplay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TableUserDisplayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_admin_store_table_stacks_employee_avatars_and_shows_overflow(): void
    {
        $admin = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $this->actingAs($admin);

        $store = Store::query()->create(['name' => 'Store Avatar Stack']);
        $employees = User::factory()->count(4)->sequence(
            ['name' => 'An Alpha'],
            ['name' => 'Binh Beta'],
            ['name' => 'Chi Gamma'],
            ['name' => 'Dung Delta'],
        )->create(['role' => UserRole::Manager]);

        foreach ($employees as $employee) {
            StoreAssignment::query()->create([
                'assignee_user_id' => $employee->id,
                'store_id' => $store->id,
                'is_active' => true,
            ]);
        }

        Livewire::test(ListStores::class)
            ->assertSee('class="aff-user-stack"', false)
            ->assertSee('title="An Alpha"', false)
            ->assertSee('+1', false)
            ->assertSee('title="Dung Delta"', false);
    }

    public function test_settings_tab_toggles_names_only_for_the_current_account(): void
    {
        $admin = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $other = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin);

        $store = Store::query()->create(['name' => 'Store Ten Cot']);
        $employee = User::factory()->create([
            'name' => 'Nhan Vien Hien Ten',
            'role' => UserRole::Manager,
        ]);
        StoreAssignment::query()->create([
            'assignee_user_id' => $employee->id,
            'store_id' => $store->id,
            'is_active' => true,
        ]);

        Livewire::test(Settings::class)
            ->assertSee('Hiển thị', false)
            ->set('data.show_table_avatars', false)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse((bool) AppSetting::current()->show_table_avatars);
        TableUserDisplay::flush();

        Livewire::test(ListStores::class)
            ->assertSee('aff-user-stack__names', false)
            ->assertSee('Nhan Vien Hien Ten', false)
            ->assertDontSee('class="aff-user-stack"', false);

        $this->actingAs($other);
        TableUserDisplay::flush();
        $this->assertTrue((bool) AppSetting::current()->show_table_avatars);

        Livewire::test(ListStores::class)
            ->assertSee('class="aff-user-stack"', false);
    }
}
