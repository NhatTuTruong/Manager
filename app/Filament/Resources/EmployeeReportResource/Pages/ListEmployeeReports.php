<?php

namespace App\Filament\Resources\EmployeeReportResource\Pages;

use App\Filament\Resources\EmployeeReportResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEmployeeReports extends ListRecords
{
    protected static string $resource = EmployeeReportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->visible(fn (): bool => EmployeeReportResource::canCreate()),
        ];
    }
}
