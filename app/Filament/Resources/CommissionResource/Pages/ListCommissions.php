<?php

namespace App\Filament\Resources\CommissionResource\Pages;

use App\Filament\Actions\ImportFinanceCsvAction;
use App\Filament\Concerns\InteractsWithPeriodFilter;
use App\Filament\Resources\CommissionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ListCommissions extends ListRecords
{
    use InteractsWithPeriodFilter;

    protected static string $resource = CommissionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImportFinanceCsvAction::commissions(),
            CreateAction::make(),
        ];
    }

    public function table(Table $table): Table
    {
        return parent::table($table)
            ->modifyQueryUsing(function (Builder $query): Builder {
                return $query
                    ->whereDate('occurred_on', '>=', $this->periodFrom()->toDateString())
                    ->whereDate('occurred_on', '<=', $this->periodUntil()->toDateString());
            });
    }
}
