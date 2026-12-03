<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Filament\Resources\CommissionResource\Pages\CreateCommission;
use App\Filament\Resources\CommissionResource\Pages\EditCommission;
use App\Filament\Resources\CommissionResource\Pages\ListCommissions;
use App\Models\Commission;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CommissionStatusTransitionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());
    }

    public function test_create_commission_rejects_paid_status(): void
    {
        $store = Store::query()->create(['name' => 'Status Create Store']);

        Livewire::test(CreateCommission::class)
            ->fillForm([
                'store_id' => $store->id,
                'occurred_on' => now()->toDateString(),
                'amount' => 25,
                'currency' => 'USD',
                'status' => CommissionStatus::Paid->value,
            ])
            ->call('create')
            ->assertHasFormErrors(['status']);

        $this->assertFalse(Commission::query()->where('store_id', $store->id)->exists());
    }

    public function test_edit_commission_can_set_paid_status(): void
    {
        $commission = $this->commission(CommissionStatus::Pending);

        Livewire::test(EditCommission::class, ['record' => $commission->getKey()])
            ->fillForm([
                'status' => CommissionStatus::Paid->value,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(CommissionStatus::Paid, $commission->fresh()->status);
    }

    public function test_paid_commission_cannot_change_to_rejected(): void
    {
        $commission = $this->commission(CommissionStatus::Paid);

        Livewire::test(EditCommission::class, ['record' => $commission->getKey()])
            ->fillForm([
                'status' => CommissionStatus::Rejected->value,
            ])
            ->call('save')
            ->assertHasFormErrors(['status']);

        $this->assertSame(CommissionStatus::Paid, $commission->fresh()->status);
    }

    public function test_leaving_paid_status_requires_confirmation(): void
    {
        $commission = $this->commission(CommissionStatus::Paid);

        Livewire::test(EditCommission::class, ['record' => $commission->getKey()])
            ->fillForm([
                'status' => CommissionStatus::Approved->value,
            ])
            ->call('save')
            ->assertHasFormErrors(['confirm_leave_paid_status']);

        $this->assertSame(CommissionStatus::Paid, $commission->fresh()->status);
    }

    public function test_leaving_paid_status_saves_after_confirmation(): void
    {
        $commission = $this->commission(CommissionStatus::Paid);

        Livewire::test(EditCommission::class, ['record' => $commission->getKey()])
            ->fillForm([
                'status' => CommissionStatus::Approved->value,
                'confirm_leave_paid_status' => true,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(CommissionStatus::Approved, $commission->fresh()->status);
    }

    public function test_bulk_status_change_blocks_paid_to_rejected(): void
    {
        $paid = $this->commission(CommissionStatus::Paid);

        Livewire::test(ListCommissions::class)
            ->callTableBulkAction('changeStatus', [$paid], data: [
                'status' => CommissionStatus::Rejected->value,
            ]);

        $this->assertSame(CommissionStatus::Paid, $paid->fresh()->status);
    }

    public function test_bulk_status_change_from_paid_requires_confirmation(): void
    {
        $paid = $this->commission(CommissionStatus::Paid);

        Livewire::test(ListCommissions::class)
            ->callTableBulkAction('changeStatus', [$paid], data: [
                'status' => CommissionStatus::Approved->value,
            ])
            ->assertHasTableBulkActionErrors(['confirm_leave_paid_status']);

        $this->assertSame(CommissionStatus::Paid, $paid->fresh()->status);
    }

    private function commission(CommissionStatus $status): Commission
    {
        $store = Store::query()->firstOrCreate(['name' => 'Status Transition Store']);

        return Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 15,
            'currency' => 'USD',
            'status' => $status,
        ]);
    }
}
