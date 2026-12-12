<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Enums\ContactType;
use App\Enums\PaymentMethod;
use App\Enums\StoreStatus;
use App\Filament\Resources\StoreResource\Pages\CreateStore;
use App\Models\Commission;
use App\Models\DataImport;
use App\Models\Payment;
use App\Models\Store;
use App\Models\User;
use App\Services\CommissionCsvService;
use App\Services\DataImportService;
use App\Services\FinanceMonthService;
use App\Services\PaymentCsvService;
use App\Services\StoreCsvService;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class FinanceCsvImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());
        Store::query()->firstOrCreate(['name' => 'Project Demo']);
    }

    public function test_commission_csv_imports_and_skips_unknown_store(): void
    {
        $path = $this->tempCsv(<<<'CSV'
store,occurred_on,amount,currency,status,order_reference,notes
Project Demo,2026-11-02,90.00,USD,approved,ProjectDemo-CSV-001,Imported
Unknown Brand,2026-11-02,12.00,USD,pending,UNK-001,
CSV);

        $stats = app(CommissionCsvService::class)->importFromPath($path);

        $this->assertSame(1, $stats['imported']);
        $this->assertSame(1, $stats['skipped']);

        $row = Commission::query()->whereOrderReference('ProjectDemo-CSV-001')->first();
        $this->assertNotNull($row);
        $this->assertSame('90.00', $row->amount);
        $this->assertSame(CommissionStatus::Approved, $row->status);
        $this->assertSame('Project Demo', $row->store?->name);
    }

    public function test_commission_csv_updates_existing_order_reference(): void
    {
        $csv = app(CommissionCsvService::class);
        $csv->importFromPath($this->tempCsv("store,occurred_on,amount,status,order_reference\nProject Demo,2026-11-01,10,pending,ProjectDemo-CSV-002\n"));
        $csv->importFromPath($this->tempCsv("store,occurred_on,amount,status,order_reference\nProject Demo,2026-11-03,25,approved,ProjectDemo-CSV-002\n"));

        $updated = Commission::query()->whereOrderReference('ProjectDemo-CSV-002')->first();
        $this->assertNotNull($updated);
        $this->assertSame(1, Commission::query()->whereOrderReference('ProjectDemo-CSV-002')->count());
        $this->assertSame('25.00', $updated->amount);
        $this->assertSame(CommissionStatus::Approved, $updated->status);
    }

    public function test_commission_csv_matches_store_name_case_and_spacing(): void
    {
        Store::query()->create(['name' => 'Ododos']);

        $path = $this->tempCsv("Store,Ngày phát sinh,Số tiền,Trạng thái\n  ododos ,03/12/2026,20,Đã duyệt\n");
        $stats = app(CommissionCsvService::class)->importFromPath($path);

        $this->assertSame(1, $stats['imported']);
        $this->assertSame([], $stats['errors']);
        $this->assertTrue(Commission::query()->where('store_id', Store::query()->where('name', 'Ododos')->value('id'))->exists());
        $ododos = Store::query()->where('name', 'Ododos')->firstOrFail();
        $this->assertSame('2026-12-03', $ododos->last_order_at?->toDateString());
        $this->assertSame('2026-12-03', $ododos->first_order_at?->toDateString());
    }

    public function test_commission_csv_rejects_invalid_status_and_paid(): void
    {
        $path = $this->tempCsv(<<<'CSV'
Store,Ngày phát sinh,Số tiền,Tiền tệ,Trạng thái
Project Demo,03/12/2026,10,USD,Đã thanh toán
Project Demo,03/12/2026,10,USD,Sai trạng thái
CSV);

        $stats = app(CommissionCsvService::class)->importFromPath($path);

        $this->assertSame(0, $stats['imported']);
        $this->assertSame(2, $stats['skipped']);
        $this->assertSame('Không thể nhập hoa hồng với trạng thái Đã thanh toán.', $stats['errors'][0]['message']);
        $this->assertStringContainsString('không hợp lệ', $stats['errors'][1]['message']);
    }

    public function test_commission_vietnamese_headers_are_accepted(): void
    {
        $path = $this->tempCsv("Tên Store,Ngày phát sinh,Số tiền,Trạng thái,Mã đơn\nProject Demo,01/11/2026,15,đã duyệt,ProjectDemo-VN-001\n");

        $stats = app(CommissionCsvService::class)->importFromPath($path);

        $row = Commission::query()->whereOrderReference('ProjectDemo-VN-001')->first();
        $this->assertSame(1, $stats['imported']);
        $this->assertNotNull($row);
        $this->assertSame('15.00', $row->amount);
        $this->assertSame(CommissionStatus::Approved, $row->status);
    }

    public function test_payment_csv_imports_and_upserts_by_reference(): void
    {
        $csv = app(PaymentCsvService::class);
        $first = $this->tempCsv(<<<'CSV'
store,paid_on,amount,currency,method,reference,notes
Project Demo,2026-11-05,150.00,USD,paypal,PAY-CSV-001,First
Unknown Brand,2026-11-05,40.00,USD,bank,PAY-UNK,
CSV);
        $stats = $csv->importFromPath($first);

        $this->assertSame(1, $stats['imported']);
        $this->assertSame(1, $stats['skipped']);

        $csv->importFromPath($this->tempCsv("store,paid_on,amount,method,reference\nProject Demo,2026-11-06,200,wise,PAY-CSV-001\n"));

        $row = Payment::query()->where('reference', 'PAY-CSV-001')->first();
        $this->assertNotNull($row);
        $this->assertSame(1, Payment::query()->where('reference', 'PAY-CSV-001')->count());
        $this->assertSame('200.00', $row->amount);
        $this->assertSame(PaymentMethod::Wise, $row->method);
    }

    public function test_store_csv_imports_vietnamese_sample_headers(): void
    {
        $path = $this->tempCsv("Tên Store,Website,Trạng thái,Ghi chú\nCsvStore,https://csv.example,Thử nghiệm,Từ mẫu\n");

        $count = app(StoreCsvService::class)->importFromPath($path);

        $this->assertSame(1, $count['imported']);
        $store = Store::query()->where('name', 'CsvStore')->first();
        $this->assertNotNull($store);
        $this->assertSame('https://csv.example', $store->website);
        $this->assertSame(StoreStatus::Testing, $store->status);
        $this->assertSame('Từ mẫu', $store->notes);
    }

    public function test_store_csv_recognizes_all_store_status_labels(): void
    {
        $csv = app(StoreCsvService::class);

        foreach (StoreStatus::cases() as $status) {
            $name = 'Status-'.$status->value;
            $path = $this->tempCsv("Tên Store,Trạng thái\n{$name},{$status->getLabel()}\n");

            $this->assertSame(1, $csv->importFromPath($path)['imported']);
            $this->assertSame($status, Store::query()->where('name', $name)->first()?->status);
        }

        $path = $this->tempCsv("Tên Store,Trạng thái\nLegacyTesting,Đang thử nghiệm\n");
        $this->assertSame(1, $csv->importFromPath($path)['imported']);
        $this->assertSame(StoreStatus::Testing, Store::query()->where('name', 'LegacyTesting')->first()?->status);
    }

    public function test_store_csv_imports_login_and_payout_email(): void
    {
        $path = $this->tempCsv("Tên Store,Link đăng nhập,Email đăng nhập,Phương thức thanh toán,Email thanh toán,Mật khẩu\nPayStore,https://app.example/login,login@brand.test,PayPal,paypal@brand.test,secret123\n");

        $count = app(StoreCsvService::class)->importFromPath($path);

        $this->assertSame(1, $count['imported']);
        $store = Store::query()->where('name', 'PayStore')->first();
        $this->assertNotNull($store);
        $this->assertSame('https://app.example/login', $store->login_url);
        $this->assertSame('login@brand.test', $store->login_email);
        $this->assertSame(PaymentMethod::Paypal, $store->payment_method);
        $this->assertSame('paypal@brand.test', $store->payment_email);
        $this->assertSame('secret123', $store->login_password);
    }

    public function test_store_csv_imports_coupon_partner_and_dates(): void
    {
        $path = $this->tempCsv("Tên Store,Website chính thức,Website coupon,URL coupon,Email đối tác,Ngày đăng ký,Ngày chạy Ads\nCouponStore,https://brand.example,https://coupon.example,https://brand.example/c/AFF,partner@brand.test,15/01/2026,01/02/2026\n");

        $count = app(StoreCsvService::class)->importFromPath($path);

        $this->assertSame(1, $count['imported']);
        $store = Store::query()->where('name', 'CouponStore')->first();
        $this->assertNotNull($store);
        $this->assertSame('https://brand.example', $store->website);
        $this->assertSame('https://coupon.example', $store->coupon_website);
        $this->assertSame('https://brand.example/c/AFF', $store->coupon_url);
        $this->assertSame('partner@brand.test', $store->registration_email);
        $contact = $store->contacts()->sole();
        $this->assertSame(ContactType::PaymentSupport, $contact->type);
        $this->assertSame('CouponStore Support', $contact->name);
        $this->assertSame('partner@brand.test', $contact->email);
        $this->assertSame('2026-01-15', $store->registered_at?->toDateString());
        $this->assertSame('2026-02-01', $store->ads_started_at?->toDateString());
    }

    public function test_store_csv_creates_a_payment_contact_for_each_partner_email(): void
    {
        $path = $this->tempCsv("Tên Store,Email đối tác\nMultiMail,\"partner@brand.test, finance@brand.test\"\n");

        $result = app(StoreCsvService::class)->importFromPath($path);

        $this->assertSame(1, $result['imported']);
        $store = Store::query()->where('name', 'MultiMail')->firstOrFail();
        $contacts = $store->contacts()->orderBy('email')->get();

        $this->assertCount(2, $contacts);
        $this->assertSame(['finance@brand.test', 'partner@brand.test'], $contacts->pluck('email')->all());
        $this->assertTrue($contacts->every(fn ($contact): bool => $contact->type === ContactType::PaymentSupport && $contact->name === 'MultiMail Support'));

        $invalid = $this->tempCsv("Tên Store,Email đối tác\nBadMail,khong-phai-email\n");
        $failed = app(StoreCsvService::class)->importFromPath($invalid);

        $this->assertSame(0, $failed['imported']);
        $this->assertSame('Email đối tác không hợp lệ.', $failed['errors'][0]['message']);
        $this->assertNull(Store::query()->where('name', 'BadMail')->first());
    }

    public function test_sample_csv_downloads_require_auth(): void
    {
        auth()->logout();

        $this->get('/samples/store.csv')->assertRedirect('/login');
        $this->get('/samples/hoa-hong.csv')->assertRedirect('/login');
        $this->get('/samples/thanh-toan.csv')->assertRedirect('/login');

        $user = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $this->actingAs($user);

        $stores = $this->get('/samples/store.csv');
        $stores->assertOk();
        $storeCsv = $stores->streamedContent();
        $this->assertStringContainsString('Tên Store', $storeCsv);
        $this->assertStringContainsString('Affiliate Link', $storeCsv);
        $this->assertStringContainsString('Mạng lưới Affiliate', $storeCsv);
        $this->assertStringContainsString('Ngày thanh toán dự kiến', $storeCsv);
        $this->assertStringContainsString('Link đăng nhập', $storeCsv);
        $this->assertStringContainsString('Email đăng nhập', $storeCsv);
        $this->assertStringContainsString('Email thanh toán', $storeCsv);
        $this->assertStringContainsString('Website chính thức', $storeCsv);
        $this->assertStringContainsString('Website coupon', $storeCsv);
        $this->assertStringContainsString('URL coupon', $storeCsv);
        $this->assertStringContainsString('Email đối tác', $storeCsv);
        $this->assertStringContainsString('Ngày đăng ký', $storeCsv);
        $this->assertStringContainsString('Ngày chạy Ads', $storeCsv);

        $commissions = $this->get('/samples/hoa-hong.csv');
        $commissions->assertOk();
        $commissionCsv = $commissions->streamedContent();
        $this->assertStringContainsString('Ngày phát sinh', $commissionCsv);
        $this->assertStringContainsString('Số tiền', $commissionCsv);
        $this->assertStringContainsString('Mã đơn', $commissionCsv);
        $this->assertStringContainsString('Số lượng đơn', $commissionCsv);
        $this->assertStringContainsString('Store Demo', $commissionCsv);
        $this->assertStringContainsString('Đã duyệt', $commissionCsv);
        $this->assertStringNotContainsString('Đã thanh toán', $commissionCsv);
        $this->assertMatchesRegularExpression('/\d{2}\/\d{2}\/\d{4}/', $commissionCsv);

        $payments = $this->get('/samples/thanh-toan.csv');
        $payments->assertOk();
        $paymentCsv = $payments->streamedContent();
        $this->assertStringContainsString('Ngày nhận', $paymentCsv);
        $this->assertStringContainsString('Phương thức', $paymentCsv);
        $this->assertStringContainsString('Mã giao dịch', $paymentCsv);
    }

    public function test_commission_excel_and_semicolon_csv_import_day_month_year(): void
    {
        $csvPath = $this->tempCsv("Store;Ngày phát sinh;Số tiền;Trạng thái;Mã đơn\nProject Demo;24/11/2026;90;Đã duyệt;ProjectDemo-SEMI-001\n");
        $csvStats = app(CommissionCsvService::class)->importFromPath($csvPath);
        $this->assertSame(1, $csvStats['imported']);
        $this->assertSame('2026-11-24', optional(Commission::query()->whereOrderReference('ProjectDemo-SEMI-001')->first())->occurred_on?->toDateString());

        $xlsxPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fin-'.uniqid().'.xlsx';
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['Store', 'Ngày phát sinh', 'Số tiền', 'Trạng thái', 'Mã đơn'],
            ['Project Demo', '25/11/2026', 120, 'Đã duyệt', 'ProjectDemo-XLSX-001'],
        ]);
        (new Xlsx($spreadsheet))->save($xlsxPath);

        $xlsxStats = app(CommissionCsvService::class)->importFromPath($xlsxPath);
        $this->assertSame(1, $xlsxStats['imported']);
        $this->assertSame('2026-11-25', optional(Commission::query()->whereOrderReference('ProjectDemo-XLSX-001')->first())->occurred_on?->toDateString());
        @unlink($xlsxPath);
    }

    public function test_closed_month_rejects_the_whole_commission_file_and_records_the_error(): void
    {
        $closed = now()->startOfMonth()->subMonth();
        app(FinanceMonthService::class)->close($closed->format('Y-m'));
        $open = now()->format('d/m/Y');
        $closedDate = $closed->format('d/m/Y');
        $path = $this->tempCsv("Store,Ngày phát sinh,Số tiền,Mã đơn\nProject Demo,{$open},10,OPEN-ROW\nProject Demo,{$closedDate},20,CLOSED-ROW\n");
        $before = Commission::query()->count();

        $result = app(DataImportService::class)->run(
            'commissions',
            'hoa-hong.csv',
            fn (): array => app(CommissionCsvService::class)->importFromPath($path),
        );

        $this->assertSame($before, Commission::query()->count());
        $this->assertFalse(Commission::query()->whereOrderReference('OPEN-ROW')->exists());
        $this->assertSame(0, $result['imported']);
        $this->assertTrue($result['blocked']);
        $this->assertSame(FinanceMonthService::IMPORT_BLOCKED_NOTE, $result['note']);
        $import = DataImport::query()->where('filename', 'hoa-hong.csv')->first();
        $this->assertNotNull($import);
        $this->assertSame(0, $import->affected_records);
        $this->assertStringContainsString('đã chốt', (string) ($import->errors[0]['message'] ?? ''));
        $this->assertSame(3, $import->errors[0]['line']);

        DataImportService::notifyResult('hoa hồng', $result, 'hoa-hong.csv', 120);
        $mailbox = app(NotificationMailbox::class);
        $mailbox->flush();
        $notifications = $mailbox->pull();
        $notification = end($notifications);
        $this->assertSame('Tháng đã chốt', $notification['title']);
        $this->assertSame('danger', $notification['status']);

        $openOnly = $this->tempCsv("Store,Ngày phát sinh,Số tiền,Mã đơn\nProject Demo,{$open},15,OPEN-ONLY\n");
        $saved = app(CommissionCsvService::class)->importFromPath($openOnly);
        $this->assertSame(1, $saved['imported']);
        $this->assertTrue(Commission::query()->whereOrderReference('OPEN-ONLY')->exists());
    }

    public function test_closed_month_rejects_the_whole_payment_file_and_records_the_error(): void
    {
        $store = Store::query()->where('name', 'Project Demo')->firstOrFail();
        $existing = Payment::query()->create([
            'store_id' => $store->id,
            'paid_on' => now()->toDateString(),
            'amount' => 40,
            'currency' => 'USD',
            'reference' => 'PAY-OPEN',
        ]);
        $closed = now()->startOfMonth()->subMonth();
        app(FinanceMonthService::class)->close($closed->format('Y-m'));
        $path = $this->tempCsv("Store,Ngày nhận,Số tiền,Mã giao dịch\nProject Demo,".now()->format('d/m/Y').",99,PAY-OPEN\nProject Demo,".$closed->format('d/m/Y').",20,PAY-CLOSED\n");
        $before = Payment::query()->count();

        $result = app(DataImportService::class)->run(
            'payments',
            'thanh-toan.csv',
            fn (): array => app(PaymentCsvService::class)->importFromPath($path),
        );

        $this->assertSame($before, Payment::query()->count());
        $this->assertSame('40.00', $existing->fresh()->amount);
        $this->assertFalse(Payment::query()->where('reference', 'PAY-CLOSED')->exists());
        $this->assertSame(0, $result['imported']);
        $this->assertTrue($result['blocked']);
        $import = DataImport::query()->where('filename', 'thanh-toan.csv')->first();
        $this->assertNotNull($import);
        $this->assertSame(0, $import->affected_records);
        $this->assertStringContainsString($closed->format('m/Y'), (string) ($import->errors[0]['message'] ?? ''));

        DataImportService::notifyResult('thanh toán', $result, 'thanh-toan.csv', 80);
        $mailbox = app(NotificationMailbox::class);
        $mailbox->flush();
        $notifications = $mailbox->pull();
        $notification = end($notifications);
        $this->assertSame('Tháng đã chốt', $notification['title']);
        $this->assertSame('danger', $notification['status']);
    }

    public function test_commission_and_payment_pages_show_csv_import(): void
    {
        $user = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $this->actingAs($user);

        $this->get('/stores')->assertOk()->assertSee('Nhập CSV', false);

        Livewire::test(CreateStore::class)
            ->assertSee('Đăng nhập sàn')
            ->assertSee('Link đăng nhập vào sàn')
            ->assertSee('Email đăng nhập')
            ->assertSee('Website chính thức')
            ->assertSee('Website coupon')
            ->assertSee('URL coupon')
            ->assertDontSee('Email đối tác')
            ->assertSee('Ngày đăng ký')
            ->assertSee('Ngày chạy Ads')
            ->assertSee('Hoa hồng & thanh toán');

        $this->get('/commissions')->assertOk()->assertSee('Nhập CSV', false);
        $this->get('/payments')->assertOk()->assertSee('Nhập CSV', false);
    }

    private function tempCsv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'fin');
        file_put_contents($path, $contents);

        return $path;
    }
}
