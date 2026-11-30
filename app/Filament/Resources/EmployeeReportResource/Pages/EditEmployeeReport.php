<?php

namespace App\Filament\Resources\EmployeeReportResource\Pages;

use App\Filament\Resources\EmployeeReportResource;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;

class EditEmployeeReport extends EditRecord
{
    protected static string $resource = EmployeeReportResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Nhân viên không được đổi báo cáo sang người khác.
        $user = Filament::auth()->user();

        if ($user instanceof User && ! $user->isAdmin()) {
            $data['assignee_user_id'] = $this->record->assignee_user_id;
        }

        return $data;
    }
}
