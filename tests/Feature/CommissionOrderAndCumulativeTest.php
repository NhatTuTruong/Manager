<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Filament\Resources\CommissionResource\Pages\CreateCommission;
use App\Filament\Resources\CommissionResource\Pages\EditCommission;
use App\Filament\Resources\CommissionResource\Pages\ListCommissions;
use App\Models\Commission;
use App\Models\Store;
use App\Models\User;
use App\Services\CommissionCsvService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CommissionOrderAndCumulativeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());
        Store::query()->firstOrCreate(['name' => 'Project Demo']);
    }

    public function test_create_commission_defaults_currency_from_store_but_allows_override(): void
    {
        $store = Store::query()->create(['name' => 'EUR Store', 'currency' => 'EUR']);

        Livewire::test(CreateCommission::class)
            ->fillForm(['store_id' => $store->id])
            ->assertFormSet(['currency' => 'EUR'])
            ->fillForm(['currency' => 'GBP'])
            ->assertFormSet(['currency' => 'GBP']);
    }

    public function test_create_commission_accepts_order_count_and_multiple_order_codes(): void
    {
        $store = Store::query()->where('name', 'Project Demo')->firstOrFail();

        Livewire::test(CreateCommission::class)
            ->fillForm([
                'store_id' => $store->id,
                'occurred_on' => now()->toDateString(),
                'amount' => 42.5,
                'currency' => 'USD',
                'status' => CommissionStatus::Approved->value,
                'order_count' => 3,
                'order_reference' => ['ORD-A', 'ORD-B', 'ORD-C'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $commission = Commission::query()->whereOrderReference('ORD-B')->first();

        $this->assertNotNull($commission);
        $this->assertSame(3, $commission->order_count);
        $this->assertSame(['ORD-A', 'ORD-B', 'ORD-C'], $commission->order_reference);
    }

    public function test_order_count_defaults_to_one_when_empty(): void
    {
        $store = Store::query()->where('name', 'Project Demo')->firstOrFail();

        Livewire::test(CreateCommission::class)
            ->fillForm([
                'store_id' => $store->id,
                'occurred_on' => now()->toDateString(),
                'amount' => 10,
                'currency' => 'USD',
                'status' => CommissionStatus::Pending->value,
                'order_count' => null,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $commission = Commission::query()->where('store_id', $store->id)->latest('id')->first();

        $this->assertNotNull($commission);
        $this->assertSame(1, $commission->order_count);
    }

    public function test_order_count_defaults_to_one_when_empty_with_order_codes(): void
    {
        $store = Store::query()->where('name', 'Project Demo')->firstOrFail();

        $commission = Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 10,
            'currency' => 'USD',
            'status' => CommissionStatus::Pending,
            'order_reference' => 'A1, B2',
        ]);

        $this->assertSame(['A1', 'B2'], $commission->order_reference);
        $this->assertSame(1, $commission->order_count);
    }

    public function test_edit_commission_empty_order_count_defaults_to_one(): void
    {
        $store = Store::query()->where('name', 'Project Demo')->firstOrFail();
        $commission = Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 10,
            'currency' => 'USD',
            'status' => CommissionStatus::Pending,
            'order_count' => 4,
        ]);

        Livewire::test(EditCommission::class, ['record' => $commission->getKey()])
            ->fillForm(['order_count' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(1, $commission->fresh()->order_count);
    }

    public function test_adding_commission_updates_store_order_dates(): void
    {
        $store = Store::query()->create(['name' => 'Order Date Store']);

        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => '2026-01-10',
            'amount' => 10,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
        ]);
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => '2026-03-05',
            'amount' => 15,
            'currency' => 'USD',
            'status' => CommissionStatus::Pending,
        ]);
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => '2026-04-01',
            'amount' => 5,
            'currency' => 'USD',
            'status' => CommissionStatus::Rejected,
        ]);

        $store->refresh();

        $this->assertSame('2026-01-10', $store->first_order_at?->toDateString());
        $this->assertSame('2026-03-05', $store->last_order_at?->toDateString());
    }

    public function test_cumulative_commission_sums_per_store_up_to_each_row(): void
    {
        $store = Store::query()->where('name', 'Project Demo')->firstOrFail();
        Commission::query()->where('store_id', $store->id)->delete();

        $first = Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => '2026-01-10',
            'amount' => 10,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
            'order_reference' => 'CUM-1',
        ]);
        $second = Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => '2026-02-10',
            'amount' => 25,
            'currency' => 'USD',
            'status' => CommissionStatus::Paid,
            'order_reference' => 'CUM-2',
        ]);
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => '2026-03-10',
            'amount' => 100,
            'currency' => 'USD',
            'status' => CommissionStatus::Rejected,
            'order_reference' => 'CUM-X',
        ]);
        $third = Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => '2026-04-10',
            'amount' => 5,
            'currency' => 'USD',
            'status' => CommissionStatus::Pending,
            'order_reference' => 'CUM-3',
        ]);

        $other = Store::query()->where('name', '!=', 'Project Demo')->firstOrFail();
        Commission::query()->create([
            'store_id' => $other->id,
            'occurred_on' => '2026-04-01',
            'amount' => 999,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
            'order_reference' => 'OTHER-1',
        ]);

        $totals = Commission::query()
            ->withCumulative()
            ->whereIn('id', [$first->id, $second->id, $third->id])
            ->orderBy('occurred_on')
            ->get()
            ->pluck('cumulative_usd', 'id');

        $this->assertEquals(10, (float) $totals[$first->id]);
        $this->assertEquals(35, (float) $totals[$second->id]);
        $this->assertEquals(40, (float) $totals[$third->id]);
    }

    public function test_commission_table_shows_cumulative_column(): void
    {
        Livewire::test(ListCommissions::class)
            ->set('selectedPeriod', 'all')
            ->assertSee('HH lũy kế')
            ->assertSee('Số đơn');
    }

    public function test_bulk_action_changes_status_of_selected_commissions(): void
    {
        $store = Store::query()->where('name', 'Project Demo')->firstOrFail();

        $selected = Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 15,
            'currency' => 'USD',
            'status' => CommissionStatus::Pending,
            'order_reference' => 'BULK-1',
        ]);
        $other = Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 20,
            'currency' => 'USD',
            'status' => CommissionStatus::Pending,
            'order_reference' => 'BULK-2',
        ]);

        Livewire::test(ListCommissions::class)
            ->callTableBulkAction('changeStatus', [$selected], data: [
                'status' => CommissionStatus::Approved->value,
            ])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSame(CommissionStatus::Approved, $selected->fresh()->status);
        $this->assertSame(CommissionStatus::Pending, $other->fresh()->status);
    }

    public function test_commission_csv_imports_multiple_codes_and_order_count(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cum');
        file_put_contents($path, "Store,Ngày phát sinh,Số tiền,Mã đơn,Số lượng đơn\nProject Demo,01/11/2026,18,\"AA-1, AA-2\",5\n");

        $stats = app(CommissionCsvService::class)->importFromPath($path);
        unlink($path);

        $row = Commission::query()->whereOrderReference('AA-2')->first();

        $this->assertSame(1, $stats['imported']);
        $this->assertNotNull($row);
        $this->assertSame(['AA-1', 'AA-2'], $row->order_reference);
        $this->assertSame(5, $row->order_count);
    }
}
