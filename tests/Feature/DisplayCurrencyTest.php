<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\CurrencyConverter;
use App\Support\DisplayCurrency;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DisplayCurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());
    }

    public function test_topbar_shows_currency_select_defaulting_to_usd(): void
    {
        $this->get('/profit-loss')
            ->assertOk()
            ->assertSee('name="currency"', false)
            ->assertSee('<option value="USD" selected>', false)
            ->assertDontSee('<option value="VND" selected>', false);

        $this->assertSame('$10.00', Money::usd(10));
    }

    public function test_choosing_vnd_is_kept_in_session_and_converts_amounts(): void
    {
        $this->from('/profit-loss')
            ->post(route('display-currency.update'), ['currency' => 'VND'])
            ->assertRedirect('/profit-loss')
            ->assertSessionHas(DisplayCurrency::SESSION_KEY, 'VND');

        $this->get('/profit-loss')
            ->assertOk()
            ->assertSee('<option value="VND" selected>', false);

        $this->assertSame('260.000 ₫', Money::usd(10));
        $this->assertSame('VND', AppSetting::current()->display_currency);
    }

    public function test_saved_display_currency_is_used_when_the_session_has_no_choice(): void
    {
        AppSetting::current()->update(['display_currency' => 'VND']);
        DisplayCurrency::flush();

        $this->get('/profit-loss')
            ->assertOk()
            ->assertSee('<option value="VND" selected>', false);

        $this->assertSame('260.000 ₫', Money::usd(10));
    }

    public function test_settings_page_saves_the_default_display_currency(): void
    {
        Livewire::test(Settings::class)
            ->set('data.display_currency', 'VND')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('VND', AppSetting::current()->display_currency);
        $this->assertSame('VND', DisplayCurrency::current());
        $this->assertSame('260.000 ₫', Money::usd(10));
    }

    public function test_usd_vnd_rate_from_settings_drives_display_and_conversion(): void
    {
        Livewire::test(Settings::class)
            ->set('data.usd_vnd_rate', 25000)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('25000.00', AppSetting::current()->usd_vnd_rate);

        DisplayCurrency::set('VND');

        $this->assertSame('250.000 ₫', Money::usd(10));
        $this->assertSame(4.0, app(CurrencyConverter::class)->toUsd(100000, 'VND'));
    }

    public function test_usd_vnd_rate_must_be_positive(): void
    {
        Livewire::test(Settings::class)
            ->set('data.usd_vnd_rate', 0)
            ->call('save')
            ->assertHasFormErrors(['usd_vnd_rate' => 'min']);
    }

    public function test_settings_update_existing_and_new_currency_rates(): void
    {
        $converter = app(CurrencyConverter::class);
        $this->assertSame(1.08, $converter->rate('EUR'));

        Livewire::test(Settings::class)
            ->set('data.currency_usd_rates.EUR', '1.25')
            ->set('data.currency_usd_rates.JPY', '0.00678912')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(12.5, $converter->toUsd(10, 'EUR'));
        $this->assertSame(67.89, $converter->toUsd(10000, 'JPY'));
        $this->assertSame(1.0, $converter->rate('USD'));
    }

    public function test_configurable_currency_rates_must_be_positive(): void
    {
        Livewire::test(Settings::class)
            ->set('data.currency_usd_rates.EUR', 0)
            ->call('save')
            ->assertHasFormErrors(['currency_usd_rates.EUR' => 'min']);

        $this->assertSame(1.08, app(CurrencyConverter::class)->rate('EUR'));
    }

    public function test_unsupported_currency_is_rejected(): void
    {
        $this->post(route('display-currency.update'), ['currency' => 'EUR'])
            ->assertSessionHasErrors('currency')
            ->assertSessionMissing(DisplayCurrency::SESSION_KEY);
    }
}
