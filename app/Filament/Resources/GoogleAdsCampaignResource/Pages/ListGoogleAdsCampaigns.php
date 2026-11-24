<?php

namespace App\Filament\Resources\GoogleAdsCampaignResource\Pages;

use App\Filament\Actions\ImportGoogleAdsCsvAction;
use App\Filament\Resources\GoogleAdsCampaignResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListGoogleAdsCampaigns extends ListRecords
{
    protected static string $resource = GoogleAdsCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImportGoogleAdsCsvAction::make(),
            CreateAction::make(),
        ];
    }
}
