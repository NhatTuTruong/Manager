<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Enums\EmployeeTaskStatus;
use App\Enums\EmploymentStatus;
use App\Enums\UserRole;
use App\Enums\WorkShift;
use App\Filament\Resources\WorkScheduleResource\Pages\CreateWorkSchedule;
use App\Filament\Resources\WorkScheduleResource\Pages\EditWorkSchedule;
use App\Filament\Resources\WorkScheduleResource\Pages\ListWorkSchedules;
use App\Models\Commission;
use App\Models\EmployeeReport;
use App\Models\EmployeeTask;
use App\Models\Store;
use App\Models\StoreAssignment;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\EmployeeReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class HrModuleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $manager;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->admin = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $this->manager = User::factory()->create([
            'role' => UserRole::Manager->value,
            'permissions' => ['stores', 'hr'],
        ]);
        $this->employee = User::factory()->create([
            'role' => UserRole::Viewer->value,
            'permissions' => ['hr'],
            'phone' => '0901234567',
            'started_at' => '2026-01-15',
            'employment_status' => EmploymentStatus::Working->value,
        ]);
    }

    public function test_employee_profile_fields_are_stored(): void
    {
        $this->assertSame('0901234567', $this->employee->phone);
        $this->assertSame('2026-01-15', $this->employee->started_at->toDateString());
        $this->assertSame(EmploymentStatus::Working, $this->employee->employment_status);
    }

    public function test_store_assignment_links_owner_store_to_employee(): void
    {
        // Chỉ Admin phân công; nhân viên chỉ thấy phân công của mình.
        $this->actingAs($this->admin);
        $store = Store::query()->create(['name' => 'Store Giao Viec']);

        $assignment = StoreAssignment::query()->create([
            'assignee_user_id' => $this->employee->id,
            'store_id' => $store->id,
            'assigned_at' => now()->toDateString(),
        ]);

        $this->assertSame($this->admin->id, $assignment->user_id);
        $this->assertSame($this->employee->id, $assignment->assignee_user_id);

        $this->actingAs($this->employee);
        $this->assertTrue(StoreAssignment::query()->whereKey($assignment->id)->exists());

        $other = User::factory()->create(['role' => UserRole::Viewer->value, 'permissions' => ['hr']]);
        $this->actingAs($other);
        $this->assertFalse(StoreAssignment::query()->whereKey($assignment->id)->exists());
    }

    public function test_assignment_can_use_any_store_in_shared_workspace(): void
    {
        $adminStore = Store::withoutGlobalScopes()->where('user_id', $this->admin->id)->firstOrFail();
        $this->actingAs($this->admin);

        $assignment = StoreAssignment::query()->create([
            'assignee_user_id' => $this->employee->id,
            'store_id' => $adminStore->id,
        ]);

        $this->assertSame($adminStore->id, $assignment->store_id);
        $this->assertSame($this->employee->id, $assignment->assignee_user_id);
    }

    public function test_tasks_have_status_flow_and_completion_time(): void
    {
        $this->actingAs($this->admin);

        $task = EmployeeTask::query()->create([
            'assignee_user_id' => $this->employee->id,
            'title' => 'Kiểm tra hoa hồng Project Demo',
            'status' => EmployeeTaskStatus::Todo,
        ]);

        $this->assertSame($this->admin->id, $task->assigned_by);
        $this->assertNull($task->completed_at);

        $task->update(['status' => EmployeeTaskStatus::Done]);

        $this->assertNotNull($task->fresh()->completed_at);

        $task->update(['status' => EmployeeTaskStatus::Doing]);

        $this->assertNull($task->fresh()->completed_at);
    }

    public function test_work_schedule_visible_to_assignee(): void
    {
        $this->actingAs($this->admin);

        $schedule = WorkSchedule::query()->create([
            'assignee_user_id' => $this->employee->id,
            'work_date' => now()->toDateString(),
            'shift' => WorkShift::Morning,
        ]);

        $this->assertSame($this->admin->id, $schedule->user_id);

        $this->actingAs($this->employee);

        $this->assertTrue(WorkSchedule::query()->whereKey($schedule->id)->exists());
    }

    public function test_work_schedule_custom_shift_requires_time_range(): void
    {
        $this->actingAs($this->admin);

        $schedule = WorkSchedule::query()->create([
            'assignee_user_id' => $this->employee->id,
            'work_date' => now()->toDateString(),
            'shift' => WorkShift::Custom,
            'start_time' => '08:30',
            'end_time' => '17:30',
        ]);

        $this->assertSame('08:30', $schedule->fresh()->start_time->format('H:i'));
        $this->assertSame('17:30', $schedule->fresh()->end_time->format('H:i'));

        $this->expectException(ValidationException::class);

        WorkSchedule::query()->create([
            'assignee_user_id' => $this->employee->id,
            'work_date' => now()->toDateString(),
            'shift' => WorkShift::Custom,
            'start_time' => '17:30',
            'end_time' => '08:30',
        ]);
    }

    public function test_work_schedule_rejects_duplicate_date_for_the_same_employee(): void
    {
        $this->actingAs($this->admin);

        WorkSchedule::query()->create([
            'assignee_user_id' => $this->employee->id,
            'work_date' => '2026-12-05',
            'shift' => WorkShift::FullDay,
        ]);

        Livewire::test(CreateWorkSchedule::class)
            ->fillForm([
                'assignee_user_id' => $this->employee->id,
                'work_date' => '2026-12-05',
                'shift' => WorkShift::Morning->value,
            ])
            ->call('create')
            ->assertHasFormErrors(['work_date']);

        $this->assertSame(1, WorkSchedule::query()->where('assignee_user_id', $this->employee->id)->whereDate('work_date', '2026-12-05')->count());

        try {
            WorkSchedule::query()->create([
                'assignee_user_id' => $this->employee->id,
                'work_date' => '2026-12-05',
                'shift' => WorkShift::Afternoon,
            ]);
            $this->fail('A duplicate work date must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('work_date', $exception->errors());
        }
    }

    public function test_work_schedule_can_be_saved_again_on_its_own_date(): void
    {
        $this->actingAs($this->admin);

        $schedule = WorkSchedule::query()->create([
            'assignee_user_id' => $this->employee->id,
            'work_date' => '2026-12-05',
            'shift' => WorkShift::FullDay,
        ]);

        Livewire::test(EditWorkSchedule::class, ['record' => $schedule->getKey()])
            ->fillForm([
                'note' => 'Giữ nguyên ngày',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Giữ nguyên ngày', $schedule->fresh()->note);
    }

    public function test_work_schedule_income_is_optional_and_stored_in_usd(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateWorkSchedule::class)
            ->fillForm([
                'assignee_user_id' => $this->employee->id,
                'work_date' => '2026-12-08',
                'shift' => WorkShift::FullDay->value,
                'income_usd' => 150,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $schedule = WorkSchedule::query()
            ->where('assignee_user_id', $this->employee->id)
            ->whereDate('work_date', '2026-12-08')
            ->firstOrFail();

        $this->assertSame('150.00', $schedule->income_usd);

        Livewire::test(CreateWorkSchedule::class)
            ->fillForm([
                'assignee_user_id' => $this->employee->id,
                'work_date' => '2026-12-09',
                'shift' => WorkShift::Morning->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertNull(
            WorkSchedule::query()->where('assignee_user_id', $this->employee->id)->whereDate('work_date', '2026-12-09')->value('income_usd'),
        );

        Livewire::test(EditWorkSchedule::class, ['record' => $schedule->getKey()])
            ->fillForm(['income_usd' => 80.5])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('80.50', $schedule->fresh()->income_usd);
    }

    public function test_work_schedule_list_uses_the_shared_period_select(): void
    {
        $this->actingAs($this->admin);

        $thisMonth = WorkSchedule::query()->create([
            'assignee_user_id' => $this->employee->id,
            'work_date' => now()->startOfMonth()->toDateString(),
            'shift' => WorkShift::FullDay,
            'income_usd' => 100,
        ]);
        $lastMonth = WorkSchedule::query()->create([
            'assignee_user_id' => $this->employee->id,
            'work_date' => now()->startOfMonth()->subMonth()->toDateString(),
            'shift' => WorkShift::Morning,
            'income_usd' => 40,
        ]);

        Livewire::test(ListWorkSchedules::class)
            ->assertSet('selectedPeriod', 'this_month')
            ->assertCanSeeTableRecords([$thisMonth])
            ->assertCanNotSeeTableRecords([$lastMonth])
            ->assertSee('Tổng')
            ->assertTableColumnSummarySet('income_usd', 'total', 100)
            ->set('selectedPeriod', 'last_month')
            ->assertCanSeeTableRecords([$lastMonth])
            ->assertCanNotSeeTableRecords([$thisMonth])
            ->assertTableColumnSummarySet('income_usd', 'total', 40)
            ->set('selectedPeriod', 'all')
            ->assertCanSeeTableRecords([$thisMonth, $lastMonth])
            ->assertTableColumnSummarySet('income_usd', 'total', 140);
    }

    public function test_report_suggestion_combines_auto_counts_with_manual_edits(): void
    {
        $this->actingAs($this->admin);
        $store = Store::query()->create(['name' => 'Store Bao Cao']);
        StoreAssignment::query()->create([
            'assignee_user_id' => $this->employee->id,
            'store_id' => $store->id,
            'is_active' => true,
        ]);
        EmployeeTask::query()->create([
            'assignee_user_id' => $this->employee->id,
            'store_id' => $store->id,
            'title' => 'Việc đã xong',
            'status' => EmployeeTaskStatus::Done,
        ]);
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->startOfMonth()->toDateString(),
            'amount' => 50,
            'status' => CommissionStatus::Approved,
        ]);

        $suggested = app(EmployeeReportService::class)->suggest($this->employee, now()->format('Y-m'));

        $this->assertSame(1, $suggested['stores_assigned']);
        $this->assertSame(1, $suggested['issues_resolved']);
        $this->assertSame(1, $suggested['commissions_updated']);

        // Số nhập tay được giữ, ô để 0 được điền gợi ý.
        $report = EmployeeReport::query()->create([
            'assignee_user_id' => $this->employee->id,
            'period_month' => now()->format('Y-m'),
            'issues_found' => 7,
            'issues_resolved' => 0,
            'stores_assigned' => 0,
        ]);

        $filled = app(EmployeeReportService::class)->fill($report);

        $this->assertSame(7, $filled->issues_found);
        $this->assertSame(1, $filled->issues_resolved);
        $this->assertSame(1, $filled->stores_assigned);
    }
}
