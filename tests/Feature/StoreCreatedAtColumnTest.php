<?php

namespace Tests\Feature;

use App\Filament\Resources\StoreResource\Pages\ListStores;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StoreCreatedAtColumnTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_list_created_at_column_is_hidden_until_shown(): void
    {
        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        $store = Store::query()->create(['name' => 'Store Ngay Tao']);
        $store->forceFill(['created_at' => '2026-03-15 08:30:00'])->save();

        $component = Livewire::test(ListStores::class);

        $column = $component->instance()->getTable()->getColumn('created_at');

        $this->assertSame('Ngày tạo', $column->getLabel());
        $this->assertTrue($column->isToggleable());
        $this->assertTrue($column->isToggledHiddenByDefault());
        $this->assertTrue($component->instance()->isTableColumnToggledHidden('created_at'));
        $component->assertDontSee('15/03/2026');

        $columns = $component->get('tableColumns');

        foreach ($columns as $index => $item) {
            if (($item['name'] ?? null) === 'created_at') {
                $columns[$index]['isToggled'] = true;
            }
        }

        $component
            ->set('tableColumns', $columns)
            ->assertSee('15/03/2026')
            ->assertTableColumnFormattedStateSet('created_at', '15/03/2026', $store);
    }

    public function test_store_list_defaults_to_newest_created_first(): void
    {
        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        $older = Store::query()->create(['name' => 'Store Cu']);
        $older->forceFill(['created_at' => '2026-01-02 08:00:00'])->save();
        $newer = Store::query()->create(['name' => 'Store Moi']);
        $newer->forceFill(['created_at' => '2026-06-01 08:00:00'])->save();

        $ids = Livewire::test(ListStores::class)->instance()->getTableRecords()->pluck('id')->all();

        $this->assertLessThan(array_search($older->id, $ids, true), array_search($newer->id, $ids, true));
    }
}
