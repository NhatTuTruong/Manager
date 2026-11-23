<?php

namespace App\Filament\Resources\AdCostResource\Pages;

use App\Filament\Resources\AdCostResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAdCost extends EditRecord
{
    protected static string $resource = AdCostResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
