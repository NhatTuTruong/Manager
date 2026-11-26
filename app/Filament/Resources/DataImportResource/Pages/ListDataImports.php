<?php

namespace App\Filament\Resources\DataImportResource\Pages;

use App\Filament\Actions\ImportFinanceCsvAction;
use App\Filament\Actions\ImportGoogleAdsCsvAction;
use App\Filament\Resources\DataImportResource;
use App\Filament\Resources\StoreResource\Pages\ListStores;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ListRecords;

class ListDataImports extends ListRecords
{
    protected static string $resource = DataImportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                ListStores::importAction()->label('Nhập Store'),
                ImportFinanceCsvAction::commissions()->label('Nhập hoa hồng'),
                ImportFinanceCsvAction::payments()->label('Nhập thanh toán'),
                ImportGoogleAdsCsvAction::make(),
            ])->label('Nhập tệp')->button(),
        ];
    }
}
