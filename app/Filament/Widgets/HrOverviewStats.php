<?php

namespace App\Filament\Widgets;

use App\Enums\EmployeeTaskStatus;
use App\Models\EmployeeTask;
use App\Models\StoreAssignment;
use App\Models\User;
use App\Models\WorkSchedule;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

/**
 * Tổng quan Nhân sự trên Dashboard:
 * - Admin: toàn đội (việc quá hạn, tới hạn, ai làm hôm nay, việc dở).
 * - Nhân viên: chỉ số liệu của chính mình.
 */
class HrOverviewStats extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Tổng quan Nhân sự';

    protected int|array|null $columns = ['default' => 1, 'sm' => 2, 'xl' => 4];

    protected function getStats(): array
    {
        $user = Auth::user();
        $isAdmin = $user instanceof User && $user->isAdmin();

        // AssigneeScope tự lọc việc/lịch theo nhân viên; admin thấy toàn đội.
        $tasks = EmployeeTask::query();
        $schedules = WorkSchedule::query()->whereDate('work_date', today());

        $overdue = (clone $tasks)->overdue()->count();
        $dueSoon = (clone $tasks)->dueSoon()
            ->whereNotIn('id', (clone $tasks)->overdue()->select('employee_tasks.id'))
            ->count();
        $open = (clone $tasks)->where('status', '!=', EmployeeTaskStatus::Done)->count();
        $doneThisMonth = (clone $tasks)
            ->where('status', EmployeeTaskStatus::Done)
            ->where('completed_at', '>=', now()->startOfMonth())
            ->count();
        $onDutyToday = (clone $schedules)->count();

        $stats = [
            Stat::make('Việc quá hạn', $overdue)
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->description($isAdmin ? 'Toàn đội, cần xử lý ngay' : 'Việc của bạn, cần xử lý ngay')
                ->color($overdue > 0 ? 'danger' : 'success'),
            Stat::make('Tới hạn 3 ngày', $dueSoon)
                ->icon(Heroicon::OutlinedClock)
                ->description('Sắp xếp ưu tiên')
                ->color($dueSoon > 0 ? 'warning' : 'success'),
            Stat::make('Việc đang dở', $open)
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->description('Chưa hoàn thành')
                ->color('gray'),
            Stat::make('Hoàn thành tháng này', $doneThisMonth)
                ->icon(Heroicon::OutlinedCheckCircle)
                ->description('Từ đầu tháng đến nay')
                ->color('success'),
            Stat::make('Đi làm hôm nay', $onDutyToday)
                ->icon(Heroicon::OutlinedCalendarDays)
                ->description($isAdmin ? 'Lượt phân ca hôm nay' : 'Ca của bạn hôm nay')
                ->color('info'),
        ];

        if ($isAdmin) {
            $stats[] = Stat::make('Nhân viên đang phụ trách', StoreAssignment::query()->where('is_active', true)->distinct()->count('assignee_user_id'))
                ->icon(Heroicon::OutlinedUsers)
                ->description('Người có Store được giao')
                ->color('info');
        }

        return $stats;
    }
}
