<?php

namespace App\Filament\Resources\EmployeeReportResource\Pages;

use App\Filament\Resources\EmployeeReportResource;
use App\Models\User;
use App\Services\EmployeeReportService;
use App\Support\Tenancy;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;

class CreateEmployeeReport extends CreateRecord
{
    protected static string $resource = EmployeeReportResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Nhân viên tạo thì báo cáo luôn gắn cho chính họ.
        $user = Filament::auth()->user();

        if ($user instanceof User && ! $user->isAdmin()) {
            $data['assignee_user_id'] = Tenancy::id();
        }

        return $this->applySuggestion($data);
    }

    /** Điền gợi ý tự động cho các ô đang để trống. */
    private function applySuggestion(array $data): array
    {
        $employeeId = $data['assignee_user_id'] ?? null;
        $period = $data['period_month'] ?? null;

        if (! $employeeId || ! $period || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $period)) {
            return $data;
        }

        $employee = Tenancy::runAs(Tenancy::id(), fn (): ?User => User::query()->whereKey($employeeId)->first());

        if (! $employee) {
            return $data;
        }

        $suggested = app(EmployeeReportService::class)->suggest($employee, (string) $period);

        foreach ($suggested as $key => $value) {
            if (! array_key_exists($key, $data) || $data[$key] === null || $data[$key] === '' || (int) $data[$key] === 0) {
                $data[$key] = $value;
            }
        }

        return $data;
    }
}
