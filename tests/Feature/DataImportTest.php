<?php

namespace Tests\Feature;

use App\Models\Commission;
use App\Models\DataImport;
use App\Models\Store;
use App\Models\User;
use App\Services\CommissionCsvService;
use App\Services\DataImportService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DataImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());
        Store::query()->firstOrCreate(['name' => 'NIIMBOT']);
    }

    public function test_history_lists_imports_and_restore_reverts_updates_and_inserts(): void
    {
        $existing = $this->commission('IMPORT-EXISTING', 10);
        $batch = $this->importCommissions();

        $this->get('/data-imports')->assertOk()->assertSee('hoa-hong.csv');
        $this->assertSame(2, $batch->affected_records);
        $this->assertSame('25.00', $existing->fresh()->amount);
        $this->assertTrue(Commission::query()->whereOrderReference('IMPORT-NEW')->exists());

        app(DataImportService::class)->restore($batch);

        $this->assertSame('10.00', $existing->fresh()->amount);
        $this->assertFalse(Commission::query()->whereOrderReference('IMPORT-NEW')->exists());
        $this->assertNotNull($batch->fresh()->restored_at);
    }

    public function test_restore_keeps_all_rows_if_one_has_changed_since_import(): void
    {
        $existing = $this->commission('IMPORT-EXISTING', 10);
        $batch = $this->importCommissions();
        $existing->update(['amount' => 99]);

        try {
            app(DataImportService::class)->restore($batch);
            $this->fail('Restoring over a later edit must fail.');
        } catch (DomainException) {
            $this->assertSame('99.00', $existing->fresh()->amount);
            $this->assertTrue(Commission::query()->whereOrderReference('IMPORT-NEW')->exists());
            $this->assertNull($batch->fresh()->restored_at);
        }
    }

    public function test_restore_does_not_cascade_delete_records_added_after_import(): void
    {
        $history = app(DataImportService::class);
        $store = $history->run('stores', 'stores.csv', fn (): Store => Store::query()->create(['name' => 'Imported Store']));
        $batch = DataImport::query()->sole();
        $commission = $this->commission('LATER-COMMISSION', 10, $store);

        try {
            $history->restore($batch);
            $this->fail('Restoring an imported Store with later dependents must fail.');
        } catch (DomainException) {
            $this->assertModelExists($store);
            $this->assertModelExists($commission);
            $this->assertNull($batch->fresh()->restored_at);
        }
    }

    public function test_failed_import_does_not_leave_partial_writes_or_history(): void
    {
        try {
            app(DataImportService::class)->run('commissions', 'invalid.csv', function (): never {
                $this->commission('IMPORT-PARTIAL', 10);

                throw new RuntimeException('Invalid file');
            });
            $this->fail('The import must fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Invalid file', $exception->getMessage());
        }

        $this->assertFalse(Commission::query()->whereOrderReference('IMPORT-PARTIAL')->exists());
        $this->assertDatabaseCount('data_imports', 0);
    }

    private function commission(string $reference, int $amount, ?Store $store = null): Commission
    {
        $store ??= Store::query()->where('name', 'NIIMBOT')->firstOrFail();

        return Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => '2026-11-01',
            'amount' => $amount,
            'currency' => 'USD',
            'status' => 'pending',
            'order_reference' => $reference,
        ]);
    }

    private function importCommissions(): DataImport
    {
        $path = tempnam(sys_get_temp_dir(), 'import');
        file_put_contents($path, "store,occurred_on,amount,status,order_reference\nNIIMBOT,2026-11-01,25,pending,IMPORT-EXISTING\nNIIMBOT,2026-11-02,12,pending,IMPORT-NEW\n");

        try {
            app(DataImportService::class)->run('commissions', 'hoa-hong.csv', fn (): array => app(CommissionCsvService::class)->importFromPath($path));
        } finally {
            unlink($path);
        }

        return DataImport::query()->sole();
    }
}
