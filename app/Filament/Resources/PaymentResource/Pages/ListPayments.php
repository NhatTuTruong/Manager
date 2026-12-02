<?php

namespace App\Filament\Resources\PaymentResource\Pages;

use App\Filament\Actions\ImportFinanceCsvAction;
use App\Filament\Concerns\InteractsWithPeriodFilter;
use App\Filament\Resources\PaymentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ListPayments extends ListRecords
{
    use InteractsWithPeriodFilter;

    protected static string $resource = PaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImportFinanceCsvAction::payments(),
            CreateAction::make(),
        ];
    }

    public function table(Table $table): Table
    {
        return parent::table($table)
            ->modifyQueryUsing(fn (Builder $query): Builder => $this->applyPeriodFilter($query, 'paid_on'));
    }
}
