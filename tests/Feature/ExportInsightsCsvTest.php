<?php

namespace Tests\Feature;

use App\Filament\Pages\ProfitLoss;
use App\Filament\Pages\Reports;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ExportInsightsCsvTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());
    }

    public function test_profit_loss_export_uses_current_table_search(): void
    {
        Store::query()->create(['name' => 'CSV Keep Store']);
        Store::query()->create(['name' => 'CSV Hide Store']);

        $page = Livewire::withQueryParams(['period' => 'all'])
            ->test(ProfitLoss::class)
            ->searchTable('CSV Keep Store')
            ->callAction('export')
            ->assertFileDownloaded('doanh-thu.csv');

        $csv = $this->csvFrom($page);

        $this->assertStringContainsString('CSV Keep Store', $csv);
        $this->assertStringNotContainsString('CSV Hide Store', $csv);
        $this->assertStringContainsString('Hoa hồng ghi nhận', $csv);
        $this->assertStringContainsString('Tổng', $csv);
    }

    public function test_reports_export_includes_on_screen_sections(): void
    {
        $page = Livewire::test(Reports::class)
            ->callAction('export')
            ->assertFileDownloaded('bao-cao.csv');

        $csv = $this->csvFrom($page);
        $store = Store::query()->orderBy('name')->firstOrFail();

        $this->assertStringContainsString('Tổng hoa hồng', $csv);
        $this->assertStringContainsString('Theo tháng', $csv);
        $this->assertStringContainsString('Chi tiết theo Store', $csv);
        $this->assertStringContainsString($store->name, $csv);
        $this->assertGreaterThanOrEqual(2, substr_count($csv, 'Tổng'));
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
