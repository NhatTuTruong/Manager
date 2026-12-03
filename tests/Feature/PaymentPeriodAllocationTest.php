<?php

namespace Tests\Feature;

use App\Filament\Pages\ProfitLoss;
use App\Filament\Resources\PaymentResource\Pages\CreatePayment;
use App\Models\Payment;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PaymentPeriodAllocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());
    }

    public function test_create_form_defaults_to_previous_month(): void
    {
        $state = Livewire::test(CreatePayment::class)->instance()->form->getRawState();
        $months = collect($state['periods'] ?? [])->pluck('period_month')->all();

        $this->assertContains(now()->subMonth()->startOfMonth()->toDateString(), $months);
    }

    public function test_multi_month_payment_shows_in_profit_loss_received_column(): void
    {
        $store = Store::query()->create(['name' => 'Ky Thanh Toan Store']);
        $october = now()->subMonths(2)->startOfMonth()->toDateString();
        $november = now()->subMonth()->startOfMonth()->toDateString();

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $october, 'amount' => 40],
                    ['period_month' => $november, 'amount' => 60],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $payment = Payment::query()->where('store_id', $store->id)->firstOrFail();
        $this->assertEqualsCanonicalizing(
            [$october, $november],
            $payment->periods->map(fn ($period) => $period->period_month->toDateString())->all(),
        );
        $this->assertEqualsCanonicalizing(
            ['40.00', '60.00'],
            $payment->periods->map(fn ($period) => (string) $period->amount)->all(),
        );

        Livewire::test(ProfitLoss::class)
            ->set('selectedPeriod', 'last_month')
            ->assertTableColumnStateSet('payments_usd', 60.0, $store);

        Livewire::test(ProfitLoss::class)
            ->set('selectedPeriod', 'this_month')
            ->assertTableColumnStateSet('payments_usd', 0.0, $store);

        Livewire::test(ProfitLoss::class)
            ->set('selectedPeriod', 'custom')
            ->set('dateFrom', now()->subMonths(2)->startOfMonth()->format('d/m/Y'))
            ->set('dateUntil', now()->subMonths(2)->endOfMonth()->format('d/m/Y'))
            ->assertTableColumnStateSet('payments_usd', 40.0, $store);
    }

    public function test_payment_without_periods_falls_back_to_paid_on_month(): void
    {
        $store = Store::query()->create(['name' => 'Ky Mac Dinh Store']);
        $payment = Payment::query()->create([
            'store_id' => $store->id,
            'paid_on' => now()->subMonth()->toDateString(),
            'amount' => 25,
            'currency' => 'USD',
        ]);

        $this->assertCount(1, $payment->fresh()->periods);
        $this->assertSame(
            now()->subMonth()->startOfMonth()->toDateString(),
            $payment->fresh()->periods->first()->period_month->toDateString(),
        );

        Livewire::test(ProfitLoss::class)
            ->set('selectedPeriod', 'last_month')
            ->assertTableColumnStateSet('payments_usd', 25.0, $store);
    }
}
