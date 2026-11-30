<?php

namespace App\Services;

use App\Enums\CommissionStatus;
use App\Enums\EmployeeTaskStatus;
use App\Models\Commission;
use App\Models\EmployeeReport;
use App\Models\User;

class EmployeeReportService
{
    /**
     * Gợi ý số liệu báo cáo cho nhân viên trong tháng: Store giao, công việc
     * theo trạng thái, hoa hồng của Store được giao trong tháng.
     *
     * @return array<string, int>
     */
    public function suggest(User $employee, string $periodMonth): array
    {
        $start = $periodMonth.'-01';
        $end = date('Y-m-d', strtotime($periodMonth.'-01 +1 month'));

        $storeIds = $employee->assignments()->where('is_active', true)->pluck('store_id');

        $tasks = $employee->tasks()->where('created_at', '>=', $start)->where('created_at', '<', $end);

        return [
            'stores_assigned' => $storeIds->count(),
            'stores_checked' => (int) $employee->tasks()
                ->where('status', EmployeeTaskStatus::Done)
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)
                ->whereNotNull('store_id')
                ->distinct()
                ->count('store_id'),
            'commissions_updated' => $storeIds->isEmpty() ? 0 : (int) Commission::query()
                ->whereIn('store_id', $storeIds)
                ->where('occurred_on', '>=', $start)->where('occurred_on', '<', $end)
                ->where('status', '!=', CommissionStatus::Rejected)
                ->count(),
            'commissions_missing' => (clone $tasks)->where('status', EmployeeTaskStatus::Todo)->count(),
            'issues_found' => (clone $tasks)->whereNotNull('store_id')->count(),
            'issues_resolved' => (clone $tasks)->where('status', EmployeeTaskStatus::Done)->count(),
        ];
    }

    public function fill(EmployeeReport $report): EmployeeReport
    {
        $suggested = $this->suggest($report->assignee, $report->period_month);

        foreach ($suggested as $key => $value) {
            if ($report->getAttribute($key) === null || $report->getAttribute($key) === 0) {
                $report->setAttribute($key, $value);
            }
        }

        return $report;
    }
}
