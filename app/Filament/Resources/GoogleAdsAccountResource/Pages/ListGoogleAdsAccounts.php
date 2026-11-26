<?php

namespace App\Filament\Resources\GoogleAdsAccountResource\Pages;

use App\Filament\Actions\ImportGoogleAdsCsvAction;
use App\Filament\Resources\GoogleAdsAccountResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListGoogleAdsAccounts extends ListRecords
{
    protected static string $resource = GoogleAdsAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImportGoogleAdsCsvAction::make(),
            CreateAction::make()->label('Thêm tài khoản Google Ads'),
        ];
    }
}
