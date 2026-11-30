<?php

namespace Tests\Feature;

use App\Enums\EmployeeTaskStatus;
use App\Enums\UserRole;
use App\Enums\WorkShift;
use App\Filament\Widgets\HrAttentionTable;
use App\Models\EmployeeTask;
use App\Models\Store;
use App\Models\StoreAssignment;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->admin = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $this->manager = User::factory()->create([
            'role' => UserRole::Manager->value,
            'permissions' => ['hr'],
        ]);
    }

    public function test_overdue_scope_and_label(): void
    {
        $this->actingAs($this->admin);

        $overdue = EmployeeTask::query()->create([
            'assignee_user_id' => $this->manager->getKey(),
            'title' => 'Việc trễ',
            'status' => EmployeeTaskStatus::Todo,
            'due_at' => now()->subDay(),
        ]);
        EmployeeTask::query()->create([
            'assignee_user_id' => $this->manager->getKey(),
            'title' => 'Việc đúng hạn',
            'status' => EmployeeTaskStatus::Todo,
            'due_at' => now()->addDay(),
        ]);
        $done = EmployeeTask::query()->create([
            'assignee_user_id' => $this->manager->getKey(),
            'title' => 'Việc xong dù quá hạn',
            'status' => EmployeeTaskStatus::Done,
            'due_at' => now()->subDays(2),
        ]);

        $this->assertSame([$overdue->getKey()], EmployeeTask::query()->overdue()->pluck('id')->all());
        $this->assertTrue($overdue->fresh()->isOverdue());
        $this->assertStringContainsString('Quá hạn', (string) $overdue->fresh()->overdueLabel());
        $this->assertFalse($done->fresh()->isOverdue());
        $this->assertNull($done->fresh()->overdueLabel());
        $this->assertSame(2, EmployeeTask::query()->dueSoon()->count());
    }

    public function test_hr_overview_stats_admin_sees_team_employee_sees_self(): void
    {
        $other = User::factory()->create(['role' => UserRole::Manager->value, 'permissions' => ['hr']]);
        $this->actingAs($this->admin);

        EmployeeTask::query()->create([
            'assignee_user_id' => $this->manager->getKey(),
            'title' => 'Việc trễ của A',
            'status' => EmployeeTaskStatus::Todo,
            'due_at' => now()->subDay(),
        ]);
        EmployeeTask::query()->create([
            'assignee_user_id' => $other->getKey(),
            'title' => 'Việc trễ của B',
            'status' => EmployeeTaskStatus::Todo,
            'due_at' => now()->subDay(),
        ]);

        // Admin thấy toàn đội (AssigneeScope bỏ qua), nhân viên chỉ thấy việc của mình.
        $this->assertSame(2, EmployeeTask::query()->overdue()->count());

        $this->actingAs($this->manager);
        $this->assertSame(1, EmployeeTask::query()->overdue()->count());
        $this->assertSame(
            ['Việc trễ của A'],
            EmployeeTask::query()->overdue()->pluck('title')->all(),
        );
    }

    public function test_hr_attention_table_visible_to_hr_users(): void
    {
        $this->actingAs($this->admin);

        StoreAssignment::query()->create([
            'assignee_user_id' => $this->manager->getKey(),
            'store_id' => Store::query()->firstOrFail()->getKey(),
            'is_active' => true,
        ]);
        WorkSchedule::query()->create([
            'assignee_user_id' => $this->manager->getKey(),
            'work_date' => today()->toDateString(),
            'shift' => WorkShift::Morning,
        ]);

        $this->assertTrue(HrAttentionTable::canView());

        $this->actingAs($this->manager);

        $this->assertTrue(HrAttentionTable::canView());
    }
}
