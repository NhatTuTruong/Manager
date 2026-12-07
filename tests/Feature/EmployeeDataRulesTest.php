<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Filament\Pages\Settings;
use App\Filament\Resources\AdCostResource;
use App\Filament\Resources\AdCostResource\Pages\ListAdCosts;
use App\Filament\Resources\CommissionResource;
use App\Filament\Resources\CommissionResource\Pages\ListCommissions;
use App\Filament\Resources\PaymentResource;
use App\Filament\Resources\PaymentResource\Pages\ListPayments;
use App\Models\AppSetting;
use App\Models\Commission;
use App\Models\Store;
use App\Models\StoreAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EmployeeDataRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_toggles_hide_new_records_but_leave_the_others_open(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $manager = $this->manager();

        $this->actingAs($admin);
        AppSetting::current();
        $this->actingAs($manager);
        AppSetting::current();

        AppSetting::withoutGlobalScopes()->update([
            'employees_can_create_payments' => false,
            'employees_can_create_ad_costs' => false,
        ]);

        $this->actingAs($manager);
        $this->assertTrue(CommissionResource::canCreate());
        $this->assertFalse(PaymentResource::canCreate());
        $this->assertFalse(AdCostResource::canCreate());
        $this->get(PaymentResource::getUrl('create'))->assertForbidden();
        $this->get(AdCostResource::getUrl('create'))->assertForbidden();
        $this->get(CommissionResource::getUrl('create'))->assertOk();

        Livewire::test(ListPayments::class)
            ->assertActionHidden('create')
            ->assertActionHidden('importPaymentsCsv');
        Livewire::test(ListCommissions::class)
            ->assertActionVisible('create')
            ->assertActionVisible('importCommissionsCsv');
        Livewire::test(ListAdCosts::class)
            ->assertActionHidden('create')
            ->assertActionHidden('importGoogleAdsCsv');

        $this->actingAs($admin);
        $this->assertTrue(PaymentResource::canCreate());
        $this->assertTrue(AdCostResource::canCreate());
    }

    public function test_admin_saves_employee_create_flags_for_every_settings_row(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $manager = $this->manager();

        $this->actingAs($admin);
        AppSetting::current();
        $this->actingAs($manager);
        AppSetting::current();

        $this->actingAs($admin);
        Livewire::test(Settings::class)
            ->assertSee('Cho phép nhân viên tạo Hoa hồng')
            ->assertSee('Cho phép nhân viên tạo Thanh toán')
            ->assertSee('Cho phép nhân viên tạo Chi phí Ads')
            ->set('data.employees_can_create_commissions', false)
            ->call('save')
            ->assertHasNoFormErrors();

        $flags = AppSetting::withoutGlobalScopes()->pluck('employees_can_create_commissions');
        $this->assertTrue($flags->isNotEmpty());
        $this->assertTrue($flags->every(fn (mixed $value): bool => (bool) $value === false));
        $this->assertTrue(AppSetting::withoutGlobalScopes()->pluck('employees_can_create_payments')->every(
            fn (mixed $value): bool => (bool) $value === true,
        ));

        $this->actingAs($manager);
        $this->assertFalse(CommissionResource::canCreate());
        $this->assertTrue(PaymentResource::canCreate());
    }

    public function test_only_admins_can_force_delete(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $manager = $this->manager();
        $this->actingAs($admin);

        $store = Store::query()->create(['name' => 'Store con hoa hong']);
        StoreAssignment::query()->create([
            'assignee_user_id' => $manager->id,
            'store_id' => $store->id,
            'is_active' => true,
        ]);
        $commission = Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 10,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
        ]);
        $commission->delete();

        $this->actingAs($manager);
        Livewire::test(ListCommissions::class)
            ->filterTable('trashed', false)
            ->assertTableActionHidden('forceDelete', $commission)
            ->assertTableActionVisible('restore', $commission);

        $this->actingAs($admin);
        Livewire::test(ListCommissions::class)
            ->filterTable('trashed', false)
            ->assertTableActionVisible('forceDelete', $commission);
    }

    private function manager(): User
    {
        return User::factory()->create([
            'role' => UserRole::Manager,
            'permissions' => [
                UserPermission::Stores->value,
                UserPermission::Commissions->value,
                UserPermission::Payments->value,
                UserPermission::AdCosts->value,
            ],
        ]);
    }
}
