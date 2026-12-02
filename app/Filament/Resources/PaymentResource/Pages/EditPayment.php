<?php

namespace App\Filament\Resources\PaymentResource\Pages;

use App\Filament\Resources\PaymentResource;
use App\Support\PaymentCommissionBalance;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPayment extends EditRecord
{
    protected static string $resource = PaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->visible(fn (): bool => PaymentResource::canDelete($this->getRecord()))];
    }

    protected function afterValidate(): void
    {
        PaymentCommissionBalance::notifyIfExceeded(
            $this->form->getState(),
            $this->getRecord()->getKey(),
        );
    }
}
