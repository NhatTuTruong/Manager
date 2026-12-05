<?php

namespace App\Filament\Concerns;

use App\Models\AppSetting;
use Filament\Tables\Table;

trait AppliesAccountTablePageSize
{
    protected static function applyAccountTablePageSize(Table $table): Table
    {
        if (request()->cookie('aff_viewport') === 'mobile') {
            return $table
                ->paginationPageOptions([20])
                ->defaultPaginationPageOption(20)
                ->persistRecordsPerPageInSession(false);
        }

        return $table
            ->paginationPageOptions(AppSetting::TABLE_PAGE_SIZES)
            ->defaultPaginationPageOption(AppSetting::tableRecordsPerPage())
            ->persistRecordsPerPageInSession(false);
    }
}
