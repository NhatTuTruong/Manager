<?php

namespace App\Filament\Concerns;

use App\Models\User;
use Filament\Facades\Filament;

trait ChecksDataManagement
{
    protected static function userCanManageData(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->canManageData();
    }
}
