<?php

namespace Tests\Feature;

use App\Enums\AdCostSource;
use App\Enums\CommissionStatus;
use App\Filament\Pages\Settings;
use App\Models\AdCost;
use App\Models\AppSetting;
use App\Models\Commission;
use App\Models\Store;
use App\Models\User;
use App\Services\StoreMetricsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OperationalAlertSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());
    }

    public function test_settings_page_saves_alert_thresholds_and_reminder_time(): void
    {
        Livewire::test(Settings::class)
            ->set('data.ads_spend_warning_usd', 25)
            ->set('data.ads_spend_warning_vnd', 400000)
            ->set('data.pending_commission_overdue_days', 21)
            ->set('data.reminder_send_time', '09:30')
            ->call('save')
            ->assertHasNoFormErrors();

        $settings = AppSetting::current();
        $this->assertSame('25.00', $settings->ads_spend_warning_usd);
        $this->assertSame('400000.00', $settings->ads_spend_warning_vnd);
        $this->assertSame(21, $settings->pending_commission_overdue_days);
        $this->assertSame('09:30:00', $settings->reminder_send_time);
    }

    public function test_store_alerts_follow_the_configured_thresholds(): void
    {
        AppSetting::current()->update([
            'ads_spend_warning_usd' => 20,
            'ads_spend_warning_vnd' => 500000,
            'pending_commission_overdue_days' => 30,
        ]);

        $quiet = Store::query()->create([
            'name' => 'Trong nguong',
            'next_payment_date' => now()->subDays(20)->toDateString(),
        ]);
        AdCost::query()->create([
            'store_id' => $quiet->id,
            'period_date' => today(),
            'source' => AdCostSource::Manual,
            'cost' => 15,
            'currency' => 'USD',
        ]);
        Commission::query()->create([
            'store_id' => $quiet->id,
            'occurred_on' => now()->subDays(20)->toDateString(),
            'amount' => 40,
            'currency' => 'USD',
            'status' => CommissionStatus::Pending,
        ]);

        $loud = Store::query()->create([
            'name' => 'Vuot nguong',
            'next_payment_date' => now()->subDays(40)->toDateString(),
        ]);
        AdCost::query()->create([
            'store_id' => $loud->id,
            'period_date' => today(),
            'source' => AdCostSource::Manual,
            'cost' => 600000,
            'currency' => 'VND',
        ]);
        Commission::query()->create([
            'store_id' => $loud->id,
            'occurred_on' => now()->subDays(40)->toDateString(),
            'amount' => 40,
            'currency' => 'USD',
            'status' => CommissionStatus::Pending,
        ]);

        $types = collect(app(StoreMetricsService::class)->alerts())
            ->groupBy(fn (array $alert): int => $alert['store']->id)
            ->map(fn ($alerts) => $alerts->pluck('type')->all());

        $this->assertNotContains('ads_spend_threshold', $types[$quiet->id] ?? []);
        $this->assertNotContains('pending_long', $types[$quiet->id] ?? []);
        $this->assertContains('ads_spend_threshold', $types[$loud->id]);
        $this->assertContains('pending_long', $types[$loud->id]);
    }
}
