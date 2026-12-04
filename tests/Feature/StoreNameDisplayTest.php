<?php

namespace Tests\Feature;

use App\Filament\Resources\StoreResource\Pages\ListStores;
use App\Models\Store;
use App\Models\User;
use App\Support\StoreNameDisplay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StoreNameDisplayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_store_names_longer_than_25_characters_are_truncated_with_a_tooltip(): void
    {
        $short = 'Denner Cashmere';
        $long = 'Cửa hàng Denner Cashmere Premium Outlet';

        $this->assertSame($short, StoreNameDisplay::shorten($short));
        $this->assertNull(StoreNameDisplay::tooltip($short));
        $this->assertSame(25, mb_strlen(StoreNameDisplay::shorten($long)));
        $this->assertSame('...', mb_substr(StoreNameDisplay::shorten($long), -3));
        $this->assertSame($long, StoreNameDisplay::tooltip($long));

        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        $store = Store::query()->create(['name' => $long]);

        $component = Livewire::test(ListStores::class)
            ->searchTable('Premium Outlet')
            ->assertTableColumnFormattedStateSet('name', StoreNameDisplay::shorten($long), $store)
            ->assertSee(StoreNameDisplay::shorten($long));

        $column = $component->instance()->getTable()->getColumn('name');
        $column->record($store);

        $this->assertSame($long, $column->getTooltip($long));
    }
}
