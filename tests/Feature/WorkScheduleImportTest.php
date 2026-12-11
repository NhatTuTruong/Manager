<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\WorkShift;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\WorkScheduleCsvService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Tests\TestCase;

class WorkScheduleImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->admin = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_valid_csv_creates_full_day_and_custom_shifts(): void
    {
        $employee = User::factory()->create([
            'name' => 'Lê Minh',
            'role' => UserRole::Viewer,
        ]);
        $path = $this->tempCsv(<<<'CSV'
Nhân viên,Ngày,Ca làm,Giờ bắt đầu,Giờ kết thúc,Thu nhập,Ghi chú
Lê Minh,11/12/2026,Cả ngày,,,,Ca cả ngày
Lê Minh,12/12/2026,Tùy chọn giờ,08:00,11:30,150,Ca tùy chỉnh
CSV);

        $stats = app(WorkScheduleCsvService::class)->importFromPath($path);

        $this->assertSame(2, $stats['imported']);
        $this->assertSame(2, $stats['rows']);
        $this->assertSame(2, $stats['valid']);
        $this->assertSame(0, $stats['invalid']);
        $this->assertSame([], $stats['errors']);

        $fullDay = WorkSchedule::query()->whereDate('work_date', '2026-12-11')->firstOrFail();
        $this->assertSame($employee->id, $fullDay->assignee_user_id);
        $this->assertSame(WorkShift::FullDay, $fullDay->shift);
        $this->assertNull($fullDay->start_time);
        $this->assertNull($fullDay->income_usd);

        $custom = WorkSchedule::query()->whereDate('work_date', '2026-12-12')->firstOrFail();
        $this->assertSame(WorkShift::Custom, $custom->shift);
        $this->assertSame('08:00', $custom->start_time?->format('H:i'));
        $this->assertSame('11:30', $custom->end_time?->format('H:i'));
        $this->assertSame('150.00', $custom->income_usd);
        $this->assertSame('Ca tùy chỉnh', $custom->note);
    }

    public function test_any_error_rejects_the_whole_file(): void
    {
        $employee = User::factory()->create([
            'name' => 'Lê Minh',
            'role' => UserRole::Viewer,
        ]);
        WorkSchedule::query()->create([
            'assignee_user_id' => $employee->id,
            'work_date' => '2026-12-11',
            'shift' => WorkShift::Morning,
        ]);
        $path = $this->tempCsv(<<<'CSV'
Nhân viên,Ngày,Ca làm
Lê Minh,12/12/2026,Ca sáng
Không có người,12/12/2026,Ca lạ
Lê Minh,11/12/2026,Cả ngày
Lê Minh,12/12/2026,Cả ngày
Lê Minh,13/12/2026,Tùy chỉnh giờ,08:00,07:00
CSV);

        $stats = app(WorkScheduleCsvService::class)->importFromPath($path);

        $this->assertSame(0, $stats['imported']);
        $this->assertSame(5, $stats['rows']);
        $this->assertSame(1, $stats['valid']);
        $this->assertSame(4, $stats['invalid']);
        $this->assertSame(1, WorkSchedule::query()->where('assignee_user_id', $employee->id)->count());
        $this->assertFalse(WorkSchedule::query()->whereDate('work_date', '2026-12-12')->exists());

        $messages = collect($stats['errors'])->pluck('message');
        $this->assertTrue($messages->contains(fn (string $message): bool => str_contains($message, 'Không tìm thấy nhân viên')));
        $this->assertTrue($messages->contains(fn (string $message): bool => str_contains($message, 'Ca làm')));
        $this->assertTrue($messages->contains(fn (string $message): bool => str_contains($message, 'đã có lịch')));
        $this->assertTrue($messages->contains(fn (string $message): bool => str_contains($message, 'lặp trong file')));
        $this->assertTrue($messages->contains(fn (string $message): bool => str_contains($message, 'giờ bắt đầu và giờ kết thúc')));
    }

    public function test_employee_cannot_import_another_persons_row_and_nothing_is_saved(): void
    {
        $employee = User::factory()->create([
            'name' => 'Lê Minh',
            'role' => UserRole::Viewer,
            'permissions' => ['hr'],
        ]);
        User::factory()->create([
            'name' => 'Trần An',
            'role' => UserRole::Viewer,
        ]);
        $this->actingAs($employee);

        $path = $this->tempCsv(<<<'CSV'
Nhân viên,Ngày,Ca làm
Lê Minh,11/12/2026,Nghỉ
Trần An,12/12/2026,Ca chiều
CSV);
        $stats = app(WorkScheduleCsvService::class)->importFromPath($path);

        $this->assertSame(0, $stats['imported']);
        $this->assertSame(0, WorkSchedule::query()->count());
        $this->assertTrue(collect($stats['errors'])->contains(
            fn (array $error): bool => str_contains($error['message'], 'Chỉ được nhập lịch cho chính bạn.'),
        ));
    }

    public function test_excel_custom_shift_imports_when_every_row_is_valid(): void
    {
        $employee = User::factory()->create([
            'name' => 'Lê Minh',
            'role' => UserRole::Viewer,
        ]);
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'schedule-'.uniqid().'.xlsx';
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['Nhân viên', 'Ngày', 'Ca làm', 'Giờ bắt đầu', 'Giờ kết thúc'],
            [$employee->name, '14/12/2026', 'Tùy chọn giờ', '09:15', '12:45'],
        ]);
        (new Xlsx($spreadsheet))->save($path);

        $stats = app(WorkScheduleCsvService::class)->importFromPath($path);

        $this->assertSame(1, $stats['imported']);
        $schedule = WorkSchedule::query()->whereDate('work_date', '2026-12-14')->firstOrFail();
        $this->assertSame('09:15', $schedule->start_time?->format('H:i'));
        $this->assertSame('12:45', $schedule->end_time?->format('H:i'));
    }

    public function test_missing_required_columns_are_rejected(): void
    {
        $path = $this->tempCsv("Ghi chú\nChỉ có ghi chú\n");

        $this->expectException(RuntimeException::class);

        app(WorkScheduleCsvService::class)->importFromPath($path);
    }

    private function tempCsv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'schedule');
        file_put_contents($path, $contents);

        return $path;
    }
}
