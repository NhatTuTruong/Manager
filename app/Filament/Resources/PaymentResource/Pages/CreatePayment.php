<?php

namespace App\Filament\Resources\PaymentResource\Pages;

use App\Filament\Resources\PaymentResource;
use App\Filament\Resources\PaymentResource\Concerns\SelectsPaymentCommissions;
use App\Support\PaymentCommissionBalance;
use Filament\Resources\Pages\CreateRecord;

class CreatePayment extends CreateRecord
{
    use SelectsPaymentCommissions;

    protected static string $resource = PaymentResource::class;

    /**
     * @var list<array<string, mixed>>
     */
    protected array $periodRows = [];

    protected function afterValidate(): void
    {
        PaymentCommissionBalance::notifyIfExceeded($this->form->getState());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        [$data, $this->periodRows] = PaymentResource::splitPeriodFormData($data);

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->getRecord()->syncPeriods($this->periodRows);
        $this->attachSelectedCommissions();
    }
}
