<?php

namespace App\Filament\Resources\EmployeeTaskResource\Pages;

use App\Filament\Resources\EmployeeTaskResource;
use App\Models\User;
use App\Support\Tenancy;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;

class CreateEmployeeTask extends CreateRecord
{
    protected static string $resource = EmployeeTaskResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Nhân viên tạo thì bản ghi luôn gắn cho chính họ.
        $user = Filament::auth()->user();

        if ($user instanceof User && ! $user->isAdmin()) {
            $data['assignee_user_id'] = Tenancy::id();
        }

        return $data;
    }
}
