<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Enums\UserRole;
use App\Filament\Pages\ProfitLoss;
use App\Filament\Pages\Reports;
use App\Filament\Resources\AdCostResource\Pages\CreateAdCost;
use App\Filament\Resources\CommissionResource\Pages\CreateCommission;
use App\Filament\Resources\PaymentResource\Pages\CreatePayment;
use App\Livewire\FinanceMonthClosureList;
use App\Models\AdCost;
use App\Models\Commission;
use App\Models\Payment;
use App\Models\Store;
use App\Models\User;
use App\Services\FinanceMonthService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class FinanceMonthCloseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_admin_close_locks_related_records_until_reopened(): void
    {
        $admin = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $this->actingAs($admin);
        $month = now()->subMonth()->format('Y-m');
        $date = now()->subMonth()->startOfMonth()->toDateString();
        $store = Store::query()->firstOrFail();

        app(FinanceMonthService::class)->close($month);

        foreach ([
            fn () => Commission::query()->create([
                'store_id' => $store->id,
                'occurred_on' => $date,
                'amount' => 10,
                'currency' => 'USD',
            ]),
            fn () => Payment::query()->create([
                'store_id' => $store->id,
                'paid_on' => $date,
                'amount' => 10,
                'currency' => 'USD',
            ]),
            fn () => AdCost::query()->create([
                'store_id' => $store->id,
                'period_date' => $date,
                'cost' => 5,
                'currency' => 'USD',
            ]),
        ] as $create) {
            try {
                $create();
                $this->fail('A closed month must reject new records.');
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('Tháng đã chốt', $exception->getMessage());
            }
        }

        Livewire::test(Reports::class)->assertSee('Đã chốt');

        app(FinanceMonthService::class)->reopen($month);

        $commission = Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => $date,
            'amount' => 10,
            'currency' => 'USD',
        ]);

        $this->assertNotNull($commission->id);
    }

    public function test_only_admin_can_close_or_reopen_from_revenue_and_reports(): void
    {
        $admin = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $manager = User::factory()->create([
            'role' => UserRole::Manager,
            'permissions' => ['profit_loss', 'reports'],
        ]);
        $month = now()->subMonth()->format('Y-m');

        $this->actingAs($manager);

        try {
            app(FinanceMonthService::class)->close($month);
            $this->fail('A manager must not close a month.');
        } catch (DomainException $exception) {
            $this->assertSame('Chỉ quản trị viên mới được chốt hoặc mở tháng.', $exception->getMessage());
        }

        Livewire::test(ProfitLoss::class)->assertActionHidden('closeFinanceMonth');
        Livewire::test(Reports::class)
            ->assertActionHidden('closeFinanceMonth')
            ->assertActionHidden('financeMonthClosures');

        $this->actingAs($admin);

        Livewire::test(ProfitLoss::class)
            ->callAction('closeFinanceMonth', data: ['month' => $month])
            ->assertNotified('Đã chốt tháng');

        $this->assertTrue(app(FinanceMonthService::class)->isClosed($month));

        Livewire::test(Reports::class)
            ->mountAction('financeMonthClosures')
            ->assertMountedActionModalSee(now()->subMonth()->format('m/Y'))
            ->assertMountedActionModalSee('AFF Admin')
            ->assertMountedActionModalSee('Mở chốt');

        Livewire::test(FinanceMonthClosureList::class)
            ->assertSee(now()->subMonth()->format('m/Y'))
            ->call('reopen', $month)
            ->assertDontSee(now()->subMonth()->format('m/Y'))
            ->assertNotNotified();

        $this->assertFalse(app(FinanceMonthService::class)->isClosed($month));
    }

    public function test_closure_list_paginates_and_drops_a_reopened_month(): void
    {
        $admin = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $this->actingAs($admin);

        foreach (range(1, 12) as $monthsAgo) {
            app(FinanceMonthService::class)->close(now()->startOfMonth()->subMonths($monthsAgo)->format('Y-m'));
        }

        $oldest = now()->startOfMonth()->subMonths(12)->format('m/Y');
        $newest = now()->subMonth()->format('m/Y');

        Livewire::test(FinanceMonthClosureList::class)
            ->assertSee($newest)
            ->assertDontSee($oldest)
            ->call('gotoPage', 2)
            ->assertSee($oldest)
            ->assertDontSee($newest)
            ->call('reopen', now()->startOfMonth()->subMonths(12)->format('Y-m'))
            ->assertDontSee($oldest);

        $this->assertSame(11, DB::table('finance_month_closures')->whereNotNull('closed_at')->count());
    }

    public function test_create_forms_warn_instead_of_saving_a_closed_month(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());
        $month = now()->subMonth()->format('Y-m');
        $date = now()->subMonth()->startOfMonth()->toDateString();
        $store = Store::query()->firstOrFail();

        app(FinanceMonthService::class)->close($month);

        $commissions = Commission::query()->count();
        $payments = Payment::query()->count();
        $adCosts = AdCost::query()->count();

        Livewire::test(CreateCommission::class)
            ->fillForm([
                'store_id' => $store->id,
                'occurred_on' => $date,
                'amount' => 10,
                'currency' => 'USD',
                'status' => CommissionStatus::Pending->value,
            ])
            ->call('create')
            ->assertHasFormErrors(['occurred_on'])
            ->assertNotified('Tháng đã chốt');

        app()->offsetUnset('finance-month-lock-notified');

        Livewire::test(CreatePayment::class)
            ->fillForm([
                'store_id' => $store->id,
                'paid_on' => now()->toDateString(),
                'currency' => 'USD',
                'periods' => [
                    ['period_month' => $date, 'amount' => 10],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors(['periods.0.period_month'])
            ->assertNotified('Tháng đã chốt');

        app()->offsetUnset('finance-month-lock-notified');

        Livewire::test(CreateAdCost::class)
            ->fillForm([
                'store_id' => $store->id,
                'period_date' => $date,
                'cost' => 5,
                'currency' => 'USD',
            ])
            ->call('create')
            ->assertHasFormErrors(['period_date'])
            ->assertNotified('Tháng đã chốt');

        $this->assertSame($commissions, Commission::query()->count());
        $this->assertSame($payments, Payment::query()->count());
        $this->assertSame($adCosts, AdCost::query()->count());
    }

    public function test_current_month_cannot_be_closed(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        $this->expectException(DomainException::class);

        app(FinanceMonthService::class)->close(now()->format('Y-m'));
    }
}
