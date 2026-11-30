<?php

namespace App\Filament\Resources\StoreAssignmentResource\Pages;

use App\Filament\Resources\StoreAssignmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStoreAssignments extends ListRecords
{
    protected static string $resource = StoreAssignmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
