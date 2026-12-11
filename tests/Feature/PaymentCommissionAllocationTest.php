<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Filament\Resources\PaymentResource\Pages\CreatePayment;
use App\Filament\Resources\PaymentResource\Pages\EditPayment;
use App\Models\Commission;
use App\Models\Currency;
use App\Models\Payment;
use App\Models\Store;
use App\Models\User;
use App\Services\CurrencyConverter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

class PaymentCommissionAllocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());
    }

    public function test_checkbox_identity_tracks_individual_and_bulk_selection(): void
    {
        $store = Store::query()->create(['name' => 'Checkbox Sync Store']);
        $month = now()->startOfMonth()->toDateString();
        $first = $this->commission($store, $month, 9, 'SYNC-9');
        $second = $this->commission($store, $month, 8, 'SYNC-8');

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'currency' => 'USD',
                'periods' => [['period_month' => $month, 'amount' => null]],
            ])
            ->assertSee('payment-commission-checkbox-'.$first->id.'-unselected', false)
            ->call('togglePaymentCommission', $second->id)
            ->assertSet('selectedCommissionIds', [$second->id])
            ->assertSee('payment-commission-checkbox-'.$second->id.'-selected', false)
            ->call('selectAllPaymentCommissions')
            ->assertSet('selectedCommissionIds', [$first->id, $second->id])
            ->assertSee('Đã chọn 2/2')
            ->assertSee('payment-commission-checkbox-'.$first->id.'-selected', false)
            ->assertSee('payment-commission-checkbox-'.$second->id.'-selected', false)
            ->call('togglePaymentCommission', $first->id)
            ->assertSet('selectedCommissionIds', [$second->id])
            ->assertSee('payment-commission-checkbox-'.$first->id.'-unselected', false)
            ->call('clearPaymentCommissions')
            ->assertSet('selectedCommissionIds', [])
            ->assertSee('Đã chọn 0/2')
            ->assertSee('payment-commission-checkbox-'.$first->id.'-unselected', false)
            ->assertSee('payment-commission-checkbox-'.$second->id.'-unselected', false)
            ->call('selectAllPaymentCommissions')
            ->assertSet('selectedCommissionIds', [$first->id, $second->id])
            ->assertSee('payment-commission-checkbox-'.$first->id.'-selected', false)
            ->assertSee('payment-commission-checkbox-'.$second->id.'-selected', false);
    }

    public function test_selecting_commissions_sets_month_amount_and_marks_them_paid(): void
    {
        $store = Store::query()->create(['name' => 'Chon HH Store']);
        $month = now()->subMonth()->startOfMonth();
        $first = $this->commission($store, $month->toDateString(), 40, 'HH-40');
        $second = $this->commission($store, $month->copy()->addDay()->toDateString(), 25, 'HH-25');
        $this->commission($store, $month->toDateString(), 10, 'HH-PENDING', CommissionStatus::Pending);

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month->toDateString(), 'amount' => 1],
                ],
            ])
            ->assertSee('HH-40')
            ->assertSee('HH-25')
            ->assertDontSee('HH-PENDING')
            ->call('selectAllPaymentCommissions')
            ->assertSet('selectedCommissionIds', [$first->id, $second->id])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $payment = Payment::query()->where('store_id', $store->id)->firstOrFail();
        $this->assertSame('65.00', $payment->amount);
        $this->assertSame('65.00', $payment->periods->first()->amount);
        $pending = Commission::query()->whereOrderReference('HH-PENDING')->firstOrFail();
        $this->assertSame(CommissionStatus::Paid, $first->fresh()->status);
        $this->assertSame($payment->id, $first->fresh()->payment_id);
        $this->assertSame(CommissionStatus::Paid, $second->fresh()->status);
        $this->assertSame(CommissionStatus::Pending, $pending->status);
        $this->assertNull($pending->payment_id);
    }

    public function test_partial_selection_pays_only_the_chosen_commissions(): void
    {
        $store = Store::query()->create(['name' => 'Mot Phan Store']);
        $month = now()->subMonth()->startOfMonth()->toDateString();
        $chosen = $this->commission($store, $month, 40, 'HH-CHON');
        $left = $this->commission($store, $month, 25, 'HH-DE');

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month, 'amount' => null],
                ],
            ])
            ->call('togglePaymentCommission', $chosen->id)
            ->call('create')
            ->assertHasNoFormErrors();

        $payment = Payment::query()->where('store_id', $store->id)->firstOrFail();
        $this->assertSame('40.00', $payment->amount);
        $this->assertSame(CommissionStatus::Paid, $chosen->fresh()->status);
        $this->assertSame($payment->id, $chosen->fresh()->payment_id);
        $this->assertSame(CommissionStatus::Approved, $left->fresh()->status);
        $this->assertNull($left->fresh()->payment_id);
    }

    public function test_server_rejects_a_commission_already_paid_by_another_payment(): void
    {
        $store = Store::query()->create(['name' => 'Trung HH Store']);
        $month = now()->subMonth()->startOfMonth()->toDateString();
        $taken = $this->commission($store, $month, 40, 'HH-TAKEN');
        $open = $this->commission($store, $month, 15, 'HH-OPEN');

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month, 'amount' => 40],
                ],
            ])
            ->set('selectedCommissionIds', [$taken->id])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month, 'amount' => 15],
                ],
            ])
            ->set('selectedCommissionIds', [$taken->id, $open->id])
            ->call('create')
            ->assertNotified('Không thể gắn hoa hồng');

        $this->assertSame(1, Payment::query()->where('store_id', $store->id)->count());
        $this->assertSame(CommissionStatus::Paid, $taken->fresh()->status);
        $this->assertSame(CommissionStatus::Approved, $open->fresh()->status);
        $this->assertNull($open->fresh()->payment_id);
    }

    public function test_saved_amount_follows_selected_commissions_when_the_form_amount_is_wrong(): void
    {
        $store = Store::query()->create(['name' => 'Sai Tien Store']);
        $month = now()->subMonth()->startOfMonth()->toDateString();
        $commission = $this->commission($store, $month, 40, 'HH-SAI');

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month, 'amount' => 1],
                ],
            ])
            ->set('selectedCommissionIds', [$commission->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('40.00', Payment::query()->where('store_id', $store->id)->firstOrFail()->amount);
    }

    public function test_two_months_split_amounts_by_the_commissions_in_each_month(): void
    {
        $store = Store::query()->create(['name' => 'Hai Thang Store']);
        $october = now()->subMonths(2)->startOfMonth();
        $november = now()->subMonth()->startOfMonth();
        $this->commission($store, $october->toDateString(), 40, 'HH-T10');
        $this->commission($store, $november->toDateString(), 60, 'HH-T11');

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $october->toDateString(), 'amount' => null],
                    ['period_month' => $november->toDateString(), 'amount' => null],
                ],
            ])
            ->call('selectAllPaymentCommissions')
            ->call('create')
            ->assertHasNoFormErrors();

        $payment = Payment::query()->where('store_id', $store->id)->firstOrFail();
        $this->assertSame('100.00', $payment->amount);
        $this->assertEqualsCanonicalizing(
            ['40.00', '60.00'],
            $payment->periods->map(fn ($period) => (string) $period->amount)->all(),
        );
    }

    public function test_commission_list_paginates_without_dropping_the_selection(): void
    {
        $store = Store::query()->create(['name' => 'Phan Trang Store']);
        $month = now()->subMonth()->startOfMonth()->toDateString();

        foreach (range(1, 12) as $index) {
            $this->commission($store, $month, 5, 'HH-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT));
        }

        $component = Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month, 'amount' => null],
                ],
            ])
            ->assertSee('HH-12')
            ->assertDontSee('HH-01')
            ->call('setPaymentCommissionPage', 2)
            ->assertSee('HH-01')
            ->assertDontSee('HH-12');

        $firstPageId = Commission::query()->whereOrderReference('HH-12')->firstOrFail()->id;
        $secondPageId = Commission::query()->whereOrderReference('HH-01')->firstOrFail()->id;

        $component
            ->call('togglePaymentCommission', $secondPageId)
            ->call('setPaymentCommissionPage', 1)
            ->call('togglePaymentCommission', $firstPageId)
            ->call('create')
            ->assertHasNoFormErrors();

        $payment = Payment::query()->where('store_id', $store->id)->firstOrFail();
        $this->assertSame('10.00', $payment->amount);
        $this->assertEqualsCanonicalizing(
            [$firstPageId, $secondPageId],
            $payment->commissions()->orderBy('id')->pluck('id')->all(),
        );
    }

    public function test_changing_the_month_drops_commissions_outside_that_month(): void
    {
        $store = Store::query()->create(['name' => 'Doi Thang Store']);
        $month = now()->subMonth()->startOfMonth();
        $other = now()->subMonths(2)->startOfMonth();
        $this->commission($store, $month->toDateString(), 40, 'HH-CU');

        $component = Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month->toDateString(), 'amount' => null],
                ],
            ])
            ->call('selectAllPaymentCommissions');

        $key = array_key_first($component->get('data.periods'));

        $component
            ->set('data.periods.'.$key.'.period_month', $other->toDateString())
            ->assertSet('selectedCommissionIds', []);
    }

    public function test_edit_can_unselect_a_commission_and_revert_it_to_approved(): void
    {
        $store = Store::query()->create(['name' => 'Sua TT Store']);
        $month = now()->subMonth()->startOfMonth()->toDateString();
        $keep = $this->commission($store, $month, 40, 'HH-GIU');
        $drop = $this->commission($store, $month, 25, 'HH-BO');

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month, 'amount' => null],
                ],
            ])
            ->call('selectAllPaymentCommissions')
            ->call('create')
            ->assertHasNoFormErrors();

        $payment = Payment::query()->where('store_id', $store->id)->firstOrFail();

        Livewire::test(EditPayment::class, ['record' => $payment->id])
            ->assertSet('selectedCommissionIds', [$keep->id, $drop->id])
            ->call('togglePaymentCommission', $drop->id)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('40.00', $payment->fresh()->amount);
        $this->assertSame(CommissionStatus::Paid, $keep->fresh()->status);
        $this->assertSame($payment->id, $keep->fresh()->payment_id);
        $this->assertSame(CommissionStatus::Approved, $drop->fresh()->status);
        $this->assertNull($drop->fresh()->payment_id);
    }

    public function test_clearing_the_selection_allows_a_manual_amount_and_releases_commissions(): void
    {
        $store = Store::query()->create(['name' => 'Nhap Tay Store']);
        $month = now()->subMonth()->startOfMonth()->toDateString();
        $commission = $this->commission($store, $month, 40, 'HH-TAY');

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month, 'amount' => null],
                ],
            ])
            ->call('selectAllPaymentCommissions')
            ->call('create')
            ->assertHasNoFormErrors();

        $payment = Payment::query()->where('store_id', $store->id)->firstOrFail();

        Livewire::test(EditPayment::class, ['record' => $payment->id])
            ->call('clearPaymentCommissions')
            ->fillForm([
                'periods' => [
                    ['period_month' => $month, 'amount' => 15],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('15.00', $payment->fresh()->amount);
        $this->assertSame(CommissionStatus::Approved, $commission->fresh()->status);
        $this->assertNull($commission->fresh()->payment_id);
    }

    public function test_deleting_a_payment_returns_its_commissions_to_approved(): void
    {
        $store = Store::query()->create(['name' => 'Xoa TT Store']);
        $month = now()->subMonth()->startOfMonth()->toDateString();
        $commission = $this->commission($store, $month, 40, 'HH-XOA');

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month, 'amount' => null],
                ],
            ])
            ->call('selectAllPaymentCommissions')
            ->call('create')
            ->assertHasNoFormErrors();

        Payment::query()->where('store_id', $store->id)->firstOrFail()->delete();

        $this->assertSame(CommissionStatus::Approved, $commission->fresh()->status);
        $this->assertNull($commission->fresh()->payment_id);
    }

    public function test_changing_a_linked_commission_updates_the_payment_total(): void
    {
        $store = Store::query()->create(['name' => 'Sua HH Store']);
        $month = now()->subMonth()->startOfMonth()->toDateString();
        $changed = $this->commission($store, $month, 40, 'HH-SUA');
        $steady = $this->commission($store, $month, 10, 'HH-GIU-2');

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month, 'amount' => null],
                ],
            ])
            ->call('selectAllPaymentCommissions')
            ->call('create')
            ->assertHasNoFormErrors();

        $payment = Payment::query()->where('store_id', $store->id)->firstOrFail();
        $changed->refresh()->update(['amount' => 80]);

        $this->assertSame('90.00', $payment->fresh()->amount);
        $this->assertSame($payment->id, $changed->fresh()->payment_id);

        $steady->refresh()->delete();

        $this->assertSame('80.00', $payment->fresh()->amount);
        $this->assertSame(CommissionStatus::Paid, $changed->fresh()->status);
    }

    public function test_leaving_paid_status_unlinks_the_commission_and_rebuilds_the_total(): void
    {
        $store = Store::query()->create(['name' => 'Roi TT Store']);
        $month = now()->subMonth()->startOfMonth()->toDateString();
        $commission = $this->commission($store, $month, 40, 'HH-ROI');

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month, 'amount' => null],
                ],
            ])
            ->call('selectAllPaymentCommissions')
            ->call('create')
            ->assertHasNoFormErrors();

        $payment = Payment::query()->where('store_id', $store->id)->firstOrFail();
        $commission->refresh()->update(['status' => CommissionStatus::Approved]);

        $this->assertNull($commission->fresh()->payment_id);
        $this->assertSame(CommissionStatus::Approved, $commission->fresh()->status);
        $this->assertSame('0.00', $payment->fresh()->amount);
        $this->assertCount(0, $payment->fresh()->periods);
    }

    public function test_vnd_commission_is_converted_into_the_payment_currency(): void
    {
        $store = Store::query()->create(['name' => 'VND HH Store', 'currency' => 'USD']);
        $month = now()->subMonth()->startOfMonth()->toDateString();
        $this->commission($store, $month, 26000, 'HH-VND', CommissionStatus::Approved, 'VND');

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month, 'amount' => null],
                ],
            ])
            ->call('selectAllPaymentCommissions')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('1.00', Payment::query()->where('store_id', $store->id)->firstOrFail()->amount);
    }

    public function test_linked_payment_keeps_the_usd_recorded_on_each_commission(): void
    {
        $store = Store::query()->create(['name' => 'Ododos Rate', 'currency' => 'GBP']);
        $month = '2026-12-01';
        $this->setRate('GBP', 1.30);
        $this->commission($store, '2026-12-05', 10, 'GBP-A', currency: 'GBP');
        $this->commission($store, '2026-12-05', 10, 'GBP-B', currency: 'GBP');
        $this->setRate('GBP', 1.40);
        $this->commission($store, '2026-12-06', 10, 'GBP-C', currency: 'GBP');
        $this->setRate('GBP', 1.50);
        $this->commission($store, '2026-12-06', 10, 'GBP-D', currency: 'GBP');

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => '2026-12-06',
                'currency' => 'GBP',
                'periods' => [
                    ['period_month' => $month, 'amount' => null],
                ],
            ])
            ->call('selectAllPaymentCommissions')
            ->call('create')
            ->assertHasNoFormErrors();

        $payment = Payment::query()->where('store_id', $store->id)->firstOrFail();
        $this->assertSame('40.00', $payment->amount);
        $this->assertSame('GBP', $payment->currency);
        $this->assertSame('55.00', $payment->amount_usd);
        $this->assertSame('55.00', $payment->periods->first()->amount_usd);

        $this->setRate('GBP', 1.30);
        $usdStore = Store::query()->create(['name' => 'Ododos Usd', 'currency' => 'GBP']);
        $this->commission($usdStore, '2026-12-05', 10, 'GBP-E', currency: 'GBP');
        $this->setRate('GBP', 1.50);
        $this->assertSame('13.00', Commission::query()->whereOrderReference('GBP-E')->firstOrFail()->amount_usd);

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $usdStore->id,
                'paid_on' => '2026-12-06',
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month, 'amount' => null],
                ],
            ])
            ->call('selectAllPaymentCommissions')
            ->call('create')
            ->assertHasNoFormErrors();

        $usdPayment = Payment::query()->where('store_id', $usdStore->id)->firstOrFail();
        $this->assertSame('13.00', $usdPayment->amount);
        $this->assertSame('13.00', $usdPayment->amount_usd);
    }

    public function test_unlinked_payment_converts_at_the_current_rate(): void
    {
        $store = Store::query()->create(['name' => 'Manual Gbp', 'currency' => 'GBP']);
        $this->setRate('EUR', 1.20);
        $this->commission($store, '2026-12-05', 10, 'EUR-OLD', currency: 'EUR');
        $this->setRate('EUR', 1.50);

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => '2026-12-06',
                'currency' => 'EUR',
                'periods' => [
                    ['period_month' => '2026-12-01', 'amount' => 10],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $manual = Payment::query()->where('store_id', $store->id)->firstOrFail();
        $this->assertSame('10.00', $manual->amount);
        $this->assertSame('15.00', $manual->amount_usd);

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => '2026-12-06',
                'currency' => 'EUR',
                'periods' => [
                    ['period_month' => '2026-12-01', 'amount' => null],
                ],
            ])
            ->call('selectAllPaymentCommissions')
            ->call('create')
            ->assertHasNoFormErrors();

        $linked = Payment::query()->where('store_id', $store->id)->whereKeyNot($manual->id)->firstOrFail();
        $this->assertSame('10.00', $linked->amount);
        $this->assertSame('12.00', $linked->amount_usd);
        $this->assertSame('12.00', $linked->periods->first()->amount_usd);
    }

    private function setRate(string $code, float $rate): void
    {
        Currency::query()->where('code', $code)->update(['usd_rate' => $rate]);
        Cache::forget(CurrencyConverter::ratesCacheKey());
        app()->forgetInstance(CurrencyConverter::class);
    }

    private function commission(
        Store $store,
        string $date,
        float $amount,
        string $code,
        CommissionStatus $status = CommissionStatus::Approved,
        string $currency = 'USD',
    ): Commission {
        return Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => $date,
            'amount' => $amount,
            'currency' => $currency,
            'status' => $status,
            'order_reference' => [$code],
        ]);
    }
}
