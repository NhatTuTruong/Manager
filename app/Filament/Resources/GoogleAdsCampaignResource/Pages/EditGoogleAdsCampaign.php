<?php

namespace App\Filament\Resources\GoogleAdsCampaignResource\Pages;

use App\Filament\Resources\GoogleAdsCampaignResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditGoogleAdsCampaign extends EditRecord
{
    protected static string $resource = GoogleAdsCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->visible(fn (): bool => GoogleAdsCampaignResource::canDelete($this->getRecord()))];
    }
}
