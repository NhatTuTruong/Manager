<?php

namespace Tests\Feature;

use App\Enums\ContactType;
use App\Filament\Resources\DataImportResource;
use App\Filament\Resources\DataImportResource\Pages\ListDataImports;
use App\Filament\Resources\StoreResource\Pages\CreateStore;
use App\Models\Commission;
use App\Models\DataImport;
use App\Models\Store;
use App\Models\User;
use App\Services\CommissionCsvService;
use App\Services\DataImportService;
use App\Services\StoreCsvService;
use DomainException;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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
        Store::query()->firstOrCreate(['name' => 'Project Demo']);
    }

    public function test_import_notifications_link_to_import_history_for_success_and_failure(): void
    {
        foreach ([1, 0] as $imported) {
            DataImportService::notifyResult('Store', ['imported' => $imported], 'stores.csv', 766);

            $mailbox = app(NotificationMailbox::class);
            $mailbox->flush();
            $notifications = $mailbox->pull();
            $notification = end($notifications);

            $this->assertSame($imported > 0 ? 'success' : 'warning', $notification['status']);
            $action = $notification['actions'][0];
            $this->assertSame('Xem chi tiết', $action['label']);
            $this->assertSame(DataImportResource::getUrl('index'), $action['url']);
        }
    }

    public function test_history_lists_imports_and_restore_reverts_updates_and_inserts(): void
    {
        $existing = $this->commission('IMPORT-EXISTING', 10);
        $batch = $this->importCommissions();

        $this->get('/data-imports')->assertOk()->assertSee('hoa-hong.csv');
        $this->assertSame(3, $batch->affected_records);
        $this->assertSame('25.00', $existing->fresh()->amount);
        $this->assertTrue(Commission::query()->whereOrderReference('IMPORT-NEW')->exists());

        Livewire::test(ListDataImports::class)
            ->callTableAction('revertImport', $batch);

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

    public function test_restore_imported_store_removes_contacts_created_with_it(): void
    {
        $history = app(DataImportService::class);
        $store = $history->run('stores', 'stores.csv', function (): Store {
            $store = Store::query()->create(['name' => 'Imported With Contact']);
            $store->contacts()->create([
                'type' => ContactType::PaymentSupport,
                'name' => 'Imported With Contact Support',
                'email' => 'partner@example.com',
            ]);

            return $store;
        });
        $batch = DataImport::query()->where('filename', 'stores.csv')->sole();

        $history->restore($batch);

        $this->assertModelMissing($store);
        $this->assertDatabaseMissing('store_contacts', ['email' => 'partner@example.com']);
        $this->assertNotNull($batch->fresh()->restored_at);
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

    public function test_store_create_rejects_duplicate_name(): void
    {
        Store::query()->create(['name' => 'Store Trung Ten']);

        Livewire::test(CreateStore::class)
            ->fillForm([
                'name' => 'store trung ten',
                'status' => 'pending',
            ])
            ->call('create')
            ->assertHasFormErrors(['name']);
    }

    public function test_import_keeps_valid_rows_and_lists_errors_on_history(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'import');
        file_put_contents($path, "Tên Store,Website\nStore Hop Le,https://ok.example\nStore Hop Le,https://dup.example\n,https://missing-name.example\nStore Loi Url,not-a-url\n");

        $result = app(DataImportService::class)->run(
            'stores',
            'stores-partial.csv',
            fn (): array => app(StoreCsvService::class)->importFromPath($path),
        );
        unlink($path);

        $this->assertSame(1, $result['imported']);
        $this->assertSame(1, $result['valid']);
        $this->assertSame(1, $result['duplicates']);
        $this->assertSame(2, $result['invalid']);
        $this->assertSame(4, $result['rows']);
        $this->assertCount(2, $result['errors']);
        $this->assertTrue(Store::query()->where('name', 'Store Hop Le')->exists());
        $this->assertFalse(Store::query()->where('name', 'Store Loi Url')->exists());

        $batch = DataImport::query()->sole();
        $this->assertSame(1, $batch->affected_records);
        $this->assertCount(2, $batch->errors);
        $this->get('/data-imports')->assertOk()->assertSee('stores-partial.csv');
    }

    public function test_commission_import_records_unknown_store_errors_but_imports_valid_rows(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'import');
        file_put_contents($path, "store,occurred_on,amount,status,order_reference\nProject Demo,2026-11-01,25,pending,IMPORT-OK\nUnknown Brand,2026-11-02,12,pending,IMPORT-BAD\n");

        $result = app(DataImportService::class)->run(
            'commissions',
            'hoa-hong-partial.csv',
            fn (): array => app(CommissionCsvService::class)->importFromPath($path),
        );
        unlink($path);

        $this->assertSame(1, $result['imported']);
        $this->assertSame(1, $result['skipped']);
        $this->assertTrue(Commission::query()->whereOrderReference('IMPORT-OK')->exists());
        $this->assertFalse(Commission::query()->whereOrderReference('IMPORT-BAD')->exists());
        $this->assertSame('Không tìm thấy Store "Unknown Brand".', $result['errors'][0]['message']);
        $this->assertCount(1, DataImport::query()->sole()->errors);
    }

    public function test_import_summary_counts_valid_rows_errors_and_duplicates(): void
    {
        $this->commission('IMPORT-EXISTING', 10);
        $path = tempnam(sys_get_temp_dir(), 'import');
        file_put_contents($path, "store,occurred_on,amount,status,order_reference\nProject Demo,2026-11-01,25,pending,IMPORT-EXISTING\nProject Demo,2026-11-02,12,pending,IMPORT-NEW\nUnknown Brand,2026-11-02,12,pending,IMPORT-BAD\n");

        $result = app(CommissionCsvService::class)->importFromPath($path);
        unlink($path);

        $this->assertSame(3, $result['rows']);
        $this->assertSame(1, $result['valid']);
        $this->assertSame(1, $result['invalid']);
        $this->assertSame(1, $result['duplicates']);

        $summary = DataImportService::summaryRows('hoa-hong-thang-12.csv', 245 * 1024, $result);

        $this->assertSame([
            'Tên file' => 'hoa-hong-thang-12.csv',
            'Dung lượng' => '245 KB',
            'Tổng số dòng' => 3,
            'Dữ liệu hợp lệ' => 1,
            'Dữ liệu lỗi' => 1,
            'Dữ liệu trùng lặp' => 1,
        ], $summary);
    }

    private function commission(string $reference, int $amount, ?Store $store = null): Commission
    {
        $store ??= Store::query()->where('name', 'Project Demo')->firstOrFail();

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
        file_put_contents($path, "store,occurred_on,amount,status,order_reference\nProject Demo,2026-11-01,25,pending,IMPORT-EXISTING\nProject Demo,2026-11-02,12,pending,IMPORT-NEW\n");

        try {
            app(DataImportService::class)->run('commissions', 'hoa-hong.csv', fn (): array => app(CommissionCsvService::class)->importFromPath($path));
        } finally {
            unlink($path);
        }

        return DataImport::query()->sole();
    }
}
