<?php

namespace Tests\Feature;

use App\Filament\Pages\ProfitLoss;
use App\Filament\Pages\Reports;
use App\Models\AffiliateNetwork;
use App\Models\AppSetting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class InsightFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());
    }

    public function test_profit_loss_filters_by_store_and_network(): void
    {
        [$impact, $cj, $impactStore, $cjStore] = $this->pairedStores();

        $byStore = Livewire::withQueryParams(['period' => 'all'])
            ->test(ProfitLoss::class)
            ->filterTable('store', $impactStore->id)
            ->callAction('export')
            ->assertFileDownloaded('doanh-thu.csv');

        $storeCsv = $this->csvFrom($byStore);
        $this->assertStringContainsString('Impact Store', $storeCsv);
        $this->assertStringNotContainsString('CJ Store', $storeCsv);

        $byNetwork = Livewire::withQueryParams(['period' => 'all'])
            ->test(ProfitLoss::class)
            ->filterTable('affiliate_network_id', $cj->id)
            ->callAction('export')
            ->assertFileDownloaded('doanh-thu.csv');

        $networkCsv = $this->csvFrom($byNetwork);
        $this->assertStringContainsString('CJ Store', $networkCsv);
        $this->assertStringNotContainsString('Impact Store', $networkCsv);
    }

    public function test_reports_filters_by_store_and_network(): void
    {
        [$impact, $cj, $impactStore, $cjStore] = $this->pairedStores();

        Livewire::test(Reports::class)
            ->set('storeId', (string) $impactStore->id)
            ->assertSee('data-store-id="'.$impactStore->id.'"', false)
            ->assertDontSee('data-store-id="'.$cjStore->id.'"', false);

        $byNetwork = Livewire::test(Reports::class)
            ->set('networkId', (string) $cj->id)
            ->assertSee('data-store-id="'.$cjStore->id.'"', false)
            ->assertDontSee('data-store-id="'.$impactStore->id.'"', false)
            ->callAction('export')
            ->assertFileDownloaded('bao-cao.csv');

        $csv = $this->csvFrom($byNetwork);
        $this->assertStringContainsString('CJ Store', $csv);
        $this->assertStringNotContainsString('Impact Store', $csv);
    }

    public function test_report_store_detail_paginates_without_changing_the_export(): void
    {
        AppSetting::current()->update(['table_records_per_page' => 10]);

        foreach (range(1, 5) as $index) {
            Store::query()->create(['name' => 'Trang Store '.$index]);
        }

        $page = Livewire::test(Reports::class);
        $firstIds = $this->storeIdsOn($page);
        $this->assertCount(10, $firstIds);
        $this->assertStringContainsString('aff-report-pager', $page->html());

        $second = $page->call('gotoStorePage', 2);
        $secondIds = $this->storeIdsOn($second);
        $this->assertCount(1, $secondIds);
        $this->assertSame([], array_intersect($firstIds, $secondIds));

        $csv = $this->csvFrom($second->callAction('export')->assertFileDownloaded('bao-cao.csv'));

        foreach ([...$firstIds, ...$secondIds] as $id) {
            $this->assertStringContainsString(Store::query()->findOrFail($id)->name, $csv);
        }

        $page->set('storeId', (string) $firstIds[0])
            ->assertSet('storePage', 1)
            ->assertDontSee('aff-report-pager', false);
    }

    /**
     * @return array{0: AffiliateNetwork, 1: AffiliateNetwork, 2: Store, 3: Store}
     */
    private function pairedStores(): array
    {
        $impact = AffiliateNetwork::query()->create(['name' => 'Filter Impact']);
        $cj = AffiliateNetwork::query()->create(['name' => 'Filter CJ']);
        $impactStore = Store::query()->create([
            'name' => 'Impact Store',
            'affiliate_network_id' => $impact->id,
        ]);
        $cjStore = Store::query()->create([
            'name' => 'CJ Store',
            'affiliate_network_id' => $cj->id,
        ]);

        return [$impact, $cj, $impactStore, $cjStore];
    }

    /**
     * @return list<string>
     */
    private function storeIdsOn(Testable $page): array
    {
        preg_match_all('/data-store-id="(\d+)"/', $page->html(), $matches);

        return $matches[1];
    }

    private function csvFrom(Testable $page): string
    {
        $encoded = data_get($page->effects, 'download.content')
            ?? data_get($page->effects, 'downloads.0.content');

        $this->assertIsString($encoded);

        $decoded = base64_decode($encoded, true);

        return is_string($decoded) ? $decoded : $encoded;
    }
}
