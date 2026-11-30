<?php

namespace App\Filament\Resources\WorkScheduleResource\Pages;

use App\Filament\Resources\WorkScheduleResource;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;

class EditWorkSchedule extends EditRecord
{
    protected static string $resource = WorkScheduleResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Nhân viên không được đổi người thực hiện sang người khác.
        $user = Filament::auth()->user();

        if ($user instanceof User && ! $user->isAdmin()) {
            $data['assignee_user_id'] = $this->record->assignee_user_id;
        }

        return $data;
    }
}
