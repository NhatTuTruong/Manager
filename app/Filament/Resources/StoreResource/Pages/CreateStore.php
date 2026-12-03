<?php

namespace App\Filament\Resources\StoreResource\Pages;

use App\Filament\Resources\StoreResource;
use App\Models\StoreAssignment;
use Filament\Resources\Pages\CreateRecord;

class CreateStore extends CreateRecord
{
    protected static string $resource = StoreResource::class;

    public function mount(): void
    {
        abort_unless(StoreResource::canCreate(), 403);

        parent::mount();
    }

    protected function afterCreate(): void
    {
        StoreAssignment::assignToCurrentUser($this->record);
    }
}
