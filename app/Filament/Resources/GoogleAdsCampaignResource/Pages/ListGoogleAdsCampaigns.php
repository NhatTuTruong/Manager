<?php

namespace App\Filament\Resources\GoogleAdsCampaignResource\Pages;

use App\Filament\Actions\ImportGoogleAdsCsvAction;
use App\Filament\Concerns\InteractsWithPeriodFilter;
use App\Filament\Resources\GoogleAdsCampaignResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ListGoogleAdsCampaigns extends ListRecords
{
    use InteractsWithPeriodFilter;

    protected static string $resource = GoogleAdsCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImportGoogleAdsCsvAction::make(),
            CreateAction::make(),
        ];
    }

    public function table(Table $table): Table
    {
        return parent::table($table)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->withSum([
                    'adCosts' => fn (Builder $adCosts): Builder => $this->applyPeriodFilter($adCosts, 'period_date'),
                ], 'cost_usd')
                ->withCount('storeCampaigns'));
    }
}
