<?php

namespace App\Filament\Resources\StoreResource\RelationManagers;

use App\Enums\AdCostSource;
use App\Filament\Concerns\ChecksDataManagement;
use App\Filament\Resources\AdCostResource;
use App\Models\AdCost;
use App\Services\AdCostArchiveService;
use App\Services\FinanceMonthService;
use App\Support\Money;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AdCostsRelationManager extends RelationManager
{
    use ChecksDataManagement;

    protected static string $relationship = 'adCosts';

    protected static ?string $title = 'Chi phí Ads';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('period_date')->label('Ngày')->required()->native(false)->displayFormat('d/m/Y')->default(now())
                ->rule(fn (): Closure => app(FinanceMonthService::class)->closedMonthRule(
                    fn (string $month): bool => app(AdCostArchiveService::class)->isClosed($month),
                )),
            TextInput::make('cost')->label('Chi phí')->numeric()->required()->prefix('$'),
            Select::make('currency')->label('Tiền tệ')->options(['USD' => 'USD', 'EUR' => 'EUR'])->default('USD'),
            Select::make('source')->label('Nguồn')->options(AdCostSource::class)->default(AdCostSource::Manual),
            TextInput::make('impressions')->label('Số lượt hiển thị')->numeric()->default(0),
            TextInput::make('clicks')->label('Clicks')->numeric()->default(0),
            TextInput::make('avg_cpc')->label('CPC Tr.bình')->numeric(),
            TextInput::make('conversion_value')->label('Conversion Value')->numeric()->default(0),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('period_date')->label('Ngày')->date('d/m/Y')->sortable(),
                TextColumn::make('cost_usd')->formatStateUsing(Money::formatter())->label('Chi phí'),
                TextColumn::make('clicks')->label('Clicks')->numeric(),
                TextColumn::make('impressions')->label('Số lượt hiển thị')->numeric(),
                TextColumn::make('avg_cpc')->label('CPC Tr.bình')->formatStateUsing(Money::currencyFormatter()),
                TextColumn::make('source')->label('Nguồn')->badge(),
            ])
            ->defaultSort('period_date', 'desc')
            ->headerActions([CreateAction::make()->visible(fn (): bool => AdCostResource::canCreate())])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (): bool => static::userCanManageData())
                    ->disabled(fn (AdCost $record): bool => $record->isMonthClosed()),
                DeleteAction::make()
                    ->visible(fn (): bool => static::userCanManageData())
                    ->disabled(fn (AdCost $record): bool => $record->isMonthClosed()),
            ]);
    }
}
