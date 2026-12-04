<?php

namespace App\Filament\Resources\PaymentResource\Pages;

use App\Filament\Resources\PaymentResource;
use App\Filament\Resources\PaymentResource\Concerns\SelectsPaymentCommissions;
use App\Support\PaymentCommissionBalance;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPayment extends EditRecord
{
    use SelectsPaymentCommissions;

    protected static string $resource = PaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->visible(fn (): bool => PaymentResource::canDelete($this->getRecord()))];
    }

    /**
     * @var list<array<string, mixed>>
     */
    protected array $periodRows = [];

    protected function afterValidate(): void
    {
        PaymentCommissionBalance::notifyIfExceeded(
            $this->form->getState(),
            $this->getRecord()->getKey(),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['periods'] = PaymentResource::periodFormState($this->getRecord());

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        [$data, $this->periodRows] = PaymentResource::splitPeriodFormData($data);

        return $data;
    }

    protected function afterSave(): void
    {
        $this->getRecord()->syncPeriods($this->periodRows);
        $this->attachSelectedCommissions();
    }
}
