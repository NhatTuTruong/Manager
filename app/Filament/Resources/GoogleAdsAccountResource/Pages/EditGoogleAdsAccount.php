<?php

namespace App\Filament\Resources\GoogleAdsAccountResource\Pages;

use App\Filament\Resources\GoogleAdsAccountResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditGoogleAdsAccount extends EditRecord
{
    protected static string $resource = GoogleAdsAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->visible(fn (): bool => GoogleAdsAccountResource::canDelete($this->getRecord()))];
    }
}
