<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings;
use App\Filament\Resources\AdCostResource\Pages\ListAdCosts;
use App\Filament\Resources\CommissionResource\Pages\ListCommissions;
use App\Filament\Resources\StoreResource\Pages\ListStores;
use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TablePageSizeSettingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());
    }

    public function test_settings_page_saves_the_table_page_size(): void
    {
        Livewire::test(Settings::class)
            ->set('data.table_records_per_page', 25)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(25, AppSetting::current()->table_records_per_page);
        $this->assertSame(25, AppSetting::tableRecordsPerPage());
    }

    public function test_store_commission_and_ad_cost_tables_use_the_saved_page_size(): void
    {
        AppSetting::current()->update(['table_records_per_page' => 10]);

        foreach ([ListStores::class, ListCommissions::class, ListAdCosts::class] as $page) {
            $this->assertSame(10, Livewire::test($page)->instance()->getTableRecordsPerPage());
            $this->assertSame([10, 25, 50], Livewire::test($page)->instance()->getTable()->getPaginationPageOptions());
        }
    }

    public function test_mobile_tables_stay_at_twenty_rows(): void
    {
        AppSetting::current()->update(['table_records_per_page' => 50]);

        $this->assertSame(
            20,
            Livewire::withCookie('aff_viewport', 'mobile')
                ->test(ListStores::class)
                ->instance()
                ->getTableRecordsPerPage(),
        );
    }
}
