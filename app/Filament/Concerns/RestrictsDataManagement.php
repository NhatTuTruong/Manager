<?php

namespace App\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;

trait RestrictsDataManagement
{
    use ChecksDataManagement;
    use ChecksSidebarPermission;

    public static function canCreate(): bool
    {
        return static::userCanManageData();
    }

    public static function canEdit(Model $record): bool
    {
        return static::userCanManageData();
    }

    public static function canDelete(Model $record): bool
    {
        return static::userCanManageData();
    }

    public static function canDeleteAny(): bool
    {
        return static::userCanManageData();
    }

}
