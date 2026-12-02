<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Filament\Resources\PaymentResource\Pages\CreatePayment;
use App\Filament\Resources\PaymentResource\Pages\EditPayment;
use App\Models\Commission;
use App\Models\Payment;
use App\Models\Store;
use App\Models\User;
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

    public function test_create_payment_warns_when_amount_exceeds_remaining_but_still_saves(): void
    {
        $store = Store::query()->create(['name' => 'Pay Warn Create']);
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 50,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
        ]);

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'amount' => 80,
                'currency' => 'USD',
            ])
            ->assertSee('Hoa hồng còn lại: $50.00')
            ->assertSee('Số tiền thanh toán lớn hơn hoa hồng còn lại')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertTrue(Payment::query()->where('store_id', $store->id)->where('amount', 80)->exists());
    }

    public function test_edit_payment_warns_against_remaining_excluding_current_row(): void
    {
        $store = Store::query()->create(['name' => 'Pay Warn Edit']);
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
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
                'amount' => 80,
                'currency' => 'USD',
            ])
            ->assertSee('Hoa hồng còn lại: $50.00')
            ->assertSee('Số tiền thanh toán lớn hơn hoa hồng còn lại')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('80.00', $payment->fresh()->amount);
    }

    public function test_create_payment_does_not_warn_when_amount_fits_remaining(): void
    {
        $store = Store::query()->create(['name' => 'Pay Warn Ok']);
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 50,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
        ]);

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'amount' => 40,
                'currency' => 'USD',
            ])
            ->assertSee('Hoa hồng còn lại: $50.00')
            ->assertDontSee('Số tiền thanh toán lớn hơn hoa hồng còn lại')
            ->call('create')
            ->assertHasNoFormErrors();
    }
}
