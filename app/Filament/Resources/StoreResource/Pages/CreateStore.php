<?php

namespace App\Filament\Resources\StoreResource\Pages;

use App\Filament\Resources\StoreResource;
use App\Models\StoreAssignment;
use App\Models\User;
use App\Support\Tenancy;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;

class CreateStore extends CreateRecord
{
    protected static string $resource = StoreResource::class;

    protected function afterCreate(): void
    {
        // Nhân viên tự tạo Store thì Store đó tự gắn vào phân công của chính họ
        // để họ quản lý được ngay; Admin vẫn thấy trong tab Phân công.
        $user = Filament::auth()->user();

        if ($user instanceof User && ! $user->isAdmin()) {
            StoreAssignment::query()->updateOrCreate(
                [
                    'store_id' => $this->record->getKey(),
                    'assignee_user_id' => Tenancy::id(),
                ],
                ['assigned_at' => now()->toDateString(), 'is_active' => true, 'handed_over_at' => null],
            );
        }
    }
}
