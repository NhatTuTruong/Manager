<?php

namespace App\Filament\Concerns;

use App\Models\AppSetting;
use App\Models\User;
use Filament\Facades\Filament;

trait ChecksDataManagement
{
    protected static function userCanManageData(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->canManageData();
    }

    protected static function allowsEmployeeCreate(string $setting): bool
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User || ! $user->canManageData()) {
            return false;
        }

        return $user->isAdmin() || AppSetting::employeesCanCreate($setting);
    }
}
