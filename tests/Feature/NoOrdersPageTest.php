<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Filament\Pages\NoOrders;
use App\Filament\Resources\StoreResource\Pages\EditStore;
use App\Models\Commission;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NoOrdersPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());
    }

    public function test_page_lists_stores_with_and_without_orders_by_default(): void
    {
        $withOrders = Store::query()->create([
            'name' => 'Store Co Don',
            'last_order_at' => now()->toDateString(),
        ]);
        $withoutOrders = Store::query()->create([
            'name' => 'Store Khong Don',
            'last_order_at' => null,
        ]);

        Commission::query()->create([
            'store_id' => $withOrders->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 10,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
            'order_count' => 2,
        ]);

        $page = Livewire::test(NoOrders::class);

        $page
            ->assertCanSeeTableRecords([$withOrders, $withoutOrders])
            ->assertTableColumnExists('orders_count')
            ->assertTableColumnExists('does_not_pay')
            ->assertTableColumnDoesNotExist('account_locked')
            ->assertTableColumnDoesNotExist('affiliate_link_changed');

        $this->assertSame('Số đơn', $page->instance()->getTable()->getColumn('orders_count')->getLabel());
        $this->assertSame('Thanh toán', $page->instance()->getTable()->getColumn('does_not_pay')->getLabel());
        $this->assertSame('Đơn hàng gần nhất', $page->instance()->getTable()->getColumn('last_order_at')->getLabel());
    }

    public function test_has_order_filter_defaults_to_all_and_can_narrow(): void
    {
        $withOrders = Store::query()->create([
            'name' => 'Filter Co Don',
            'last_order_at' => now()->toDateString(),
        ]);
        $withoutOrders = Store::query()->create([
            'name' => 'Filter Khong Don',
            'last_order_at' => null,
        ]);

        Livewire::test(NoOrders::class)
            ->assertCanSeeTableRecords([$withOrders, $withoutOrders])
            ->filterTable('has_order', 'yes')
            ->assertCanSeeTableRecords([$withOrders])
            ->assertCanNotSeeTableRecords([$withoutOrders])
            ->filterTable('has_order', 'no')
            ->assertCanSeeTableRecords([$withoutOrders])
            ->assertCanNotSeeTableRecords([$withOrders]);
    }

    public function test_store_edit_saves_does_not_pay_and_page_marks_it(): void
    {
        $store = Store::query()->create(['name' => 'Store Khong Thanh Toan']);

        Livewire::test(EditStore::class, ['record' => $store->getKey()])
            ->fillForm(['does_not_pay' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($store->fresh()->does_not_pay);

        Livewire::test(NoOrders::class)
            ->assertTableColumnStateSet('does_not_pay', true, $store->fresh());

        $fresh = $store->fresh();
        $nameColumn = Livewire::test(NoOrders::class)->instance()->getTable()->getColumn('name');
        $nameColumn->record($fresh);
        $this->assertSame('danger', $nameColumn->getColor($fresh->name));
    }

    public function test_payment_filter_defaults_to_all_and_can_narrow(): void
    {
        $pays = Store::query()->create([
            'name' => 'Store Co Thanh Toan',
            'does_not_pay' => false,
        ]);
        $doesNotPay = Store::query()->create([
            'name' => 'Store Khong Thanh Toan Filter',
            'does_not_pay' => true,
        ]);

        Livewire::test(NoOrders::class)
            ->assertCanSeeTableRecords([$pays, $doesNotPay])
            ->filterTable('does_not_pay', 'no')
            ->assertCanSeeTableRecords([$doesNotPay])
            ->assertCanNotSeeTableRecords([$pays])
            ->filterTable('does_not_pay', 'yes')
            ->assertCanSeeTableRecords([$pays])
            ->assertCanNotSeeTableRecords([$doesNotPay]);
    }
}
