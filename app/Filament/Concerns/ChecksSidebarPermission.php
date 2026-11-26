<?php

namespace App\Filament\Concerns;

use App\Models\User;
use Filament\Facades\Filament;

trait ChecksSidebarPermission
{
    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();
        $permission = static::$permissionKey ?? null;

        return $user instanceof User
            && ($user->isAdmin() || ($permission !== null && $user->canAccessPermission($permission)));
    }
}
