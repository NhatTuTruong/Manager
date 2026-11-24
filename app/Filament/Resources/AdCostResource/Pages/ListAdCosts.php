<?php

namespace App\Filament\Resources\AdCostResource\Pages;

use App\Filament\Actions\ImportGoogleAdsCsvAction;
use App\Filament\Resources\AdCostResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAdCosts extends ListRecords
{
    protected static string $resource = AdCostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImportGoogleAdsCsvAction::make(),
            CreateAction::make(),
        ];
    }
}
