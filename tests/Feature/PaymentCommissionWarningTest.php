<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Filament\Resources\PaymentResource\Pages\CreatePayment;
use App\Filament\Resources\PaymentResource\Pages\EditPayment;
use App\Models\Commission;
use App\Models\Payment;
use App\Models\Store;
use App\Models\User;
use App\Support\DisplayCurrency;
use App\Support\PaymentCommissionBalance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PaymentCommissionWarningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());
    }

    public function test_remaining_commission_excludes_rejected_and_other_payments(): void
    {
        $store = Store::query()->create(['name' => 'Pay Warn Store']);

        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 100,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
        ]);
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 40,
            'currency' => 'USD',
            'status' => CommissionStatus::Rejected,
        ]);
        $existing = Payment::query()->create([
            'store_id' => $store->id,
            'paid_on' => now()->toDateString(),
            'amount' => 30,
            'currency' => 'USD',
        ]);

        $this->assertSame(70.0, $store->remainingCommissionUsd());
        $this->assertSame(100.0, $store->remainingCommissionUsd($existing->id));
        $this->assertTrue(PaymentCommissionBalance::exceeds($store->id, 80, 'USD'));
        $this->assertFalse(PaymentCommissionBalance::exceeds($store->id, 70, 'USD'));
    }

    public function test_create_payment_shows_cumulative_and_outstanding_commission(): void
    {
        $store = Store::query()->create(['name' => 'Pay Header Store']);
        $month = now()->subMonth()->startOfMonth();
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => $month->toDateString(),
            'amount' => 100,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
        ]);
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => $month->copy()->subMonth()->toDateString(),
            'amount' => 40,
            'currency' => 'USD',
            'status' => CommissionStatus::Rejected,
        ]);
        Payment::query()->create([
            'store_id' => $store->id,
            'paid_on' => now()->toDateString(),
            'amount' => 30,
            'currency' => 'USD',
        ]);

        $this->assertSame(100.0, PaymentCommissionBalance::cumulativeUsd($store->id));
        $this->assertSame(70.0, PaymentCommissionBalance::remainingUsd($store->id));

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month->toDateString(), 'amount' => 10],
                ],
            ])
            ->assertSee('Hoa hồng lũy kế: $100.00')
            ->assertSee('Tổng hoa hồng còn phải nhận: $70.00');
    }

    public function test_create_payment_defaults_currency_from_store_but_allows_override(): void
    {
        $store = Store::query()->create(['name' => 'VND Pay Store', 'currency' => 'VND']);

        Livewire::test(CreatePayment::class)
            ->fillForm(['store_id' => $store->id])
            ->assertFormSet(['currency' => 'VND'])
            ->fillForm(['currency' => 'USD'])
            ->assertFormSet(['currency' => 'USD']);
    }

    public function test_create_payment_shows_approved_commission_for_selected_month(): void
    {
        $store = Store::query()->create(['name' => 'Pay Month Hint']);
        $month = now()->subMonth()->startOfMonth();
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => $month->toDateString(),
            'amount' => 50,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
        ]);
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => $month->toDateString(),
            'amount' => 30,
            'currency' => 'USD',
            'status' => CommissionStatus::Paid,
        ]);

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month->toDateString(), 'amount' => 80],
                ],
            ])
            ->assertSee('Hoa hồng đã duyệt tháng '.$month->format('m/Y').': $50.00')
            ->assertDontSee('Hoa hồng đã duyệt tháng '.$month->format('m/Y').': $80.00')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertTrue(Payment::query()->where('store_id', $store->id)->where('amount', 80)->exists());
    }

    public function test_edit_payment_warns_against_remaining_excluding_current_row(): void
    {
        $store = Store::query()->create(['name' => 'Pay Warn Edit']);
        $month = now()->subMonth()->startOfMonth();
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => $month->toDateString(),
            'amount' => 50,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
        ]);
        $payment = Payment::query()->create([
            'store_id' => $store->id,
            'paid_on' => now()->toDateString(),
            'amount' => 20,
            'currency' => 'USD',
        ]);

        Livewire::test(EditPayment::class, ['record' => $payment->id])
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month->toDateString(), 'amount' => 80],
                ],
            ])
            ->assertSee('Hoa hồng đã duyệt tháng '.$month->format('m/Y').': $50.00')
            ->assertSee('Hoa hồng lũy kế: $50.00')
            ->assertSee('Tổng hoa hồng còn phải nhận: $50.00')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('80.00', $payment->fresh()->amount);
    }

    public function test_create_payment_does_not_warn_when_amount_fits_remaining(): void
    {
        $store = Store::query()->create(['name' => 'Pay Warn Ok']);
        $month = now()->subMonth()->startOfMonth();
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => $month->toDateString(),
            'amount' => 50,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
        ]);

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $month->toDateString(), 'amount' => 40],
                ],
            ])
            ->assertSee('Hoa hồng đã duyệt tháng '.$month->format('m/Y').': $50.00')
            ->assertDontSee('Số tiền thanh toán lớn hơn hoa hồng còn lại')
            ->call('create')
            ->assertHasNoFormErrors();
    }

    public function test_payment_period_hints_use_the_store_currency(): void
    {
        $store = Store::query()->create(['name' => 'EUR Brand', 'currency' => 'EUR']);
        $month = now()->subMonth()->startOfMonth();
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => $month->toDateString(),
            'amount' => 55,
            'currency' => 'EUR',
            'status' => CommissionStatus::Approved,
        ]);
        Payment::query()->create([
            'store_id' => $store->id,
            'paid_on' => now()->toDateString(),
            'amount' => 20,
            'currency' => 'EUR',
        ]);

        DisplayCurrency::set('VND');

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'EUR',
                'periods' => [
                    ['period_month' => $month->toDateString(), 'amount' => 10],
                ],
            ])
            ->assertSee('Hoa hồng lũy kế: €55.00')
            ->assertSee('Tổng hoa hồng còn phải nhận: €35.00')
            ->assertSee('Hoa hồng đã duyệt tháng '.$month->format('m/Y').': €55.00')
            ->assertDontSee('Hoa hồng lũy kế: $');
    }
}
