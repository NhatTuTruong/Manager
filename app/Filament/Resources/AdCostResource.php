<?php

namespace App\Filament\Resources;

use App\Enums\AdCostSource;
use App\Enums\NavGroup;
use App\Filament\Resources\AdCostResource\Pages;
use App\Models\AdCost;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AdCostResource extends Resource
{
    protected static ?string $model = AdCost::class;

    protected static ?string $navigationLabel = 'Chi phí Ads';

    protected static ?string $modelLabel = 'chi phí Ads';

    protected static ?string $pluralModelLabel = 'chi phí Ads';

    protected static ?string $navigationParentItem = 'Google Ads';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Advertising;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('store_id')->label('Store')->relationship('store', 'name')->searchable()->preload()->required(),
                Select::make('google_ads_campaign_id')->label('Campaign')->relationship('campaign', 'name')->searchable()->preload(),
                DatePicker::make('period_date')->label('Ngày')->required()->native(false)->displayFormat('d/m/Y')->default(now()),
                Select::make('source')->label('Nguồn')->options(AdCostSource::class)->default(AdCostSource::Manual),
                TextInput::make('cost')->label('Chi phí')->numeric()->required()->prefix('$'),
                Select::make('currency')->label('Tiền tệ')->options(['USD' => 'USD', 'EUR' => 'EUR', 'VND' => 'VND'])->default('USD'),
                TextInput::make('impressions')->label('Số lượt hiển thị')->numeric()->default(0),
                TextInput::make('clicks')->label('Clicks')->numeric()->default(0),
                TextInput::make('avg_cpc')->label('CPC Tr.bình')->numeric()->default(null),
                TextInput::make('conversion_value')->label('Conversion Value')->numeric()->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('store.name')->label('Store')->searchable()->sortable(),
                TextColumn::make('campaign.name')->label('Campaign')->placeholder('—'),
                TextColumn::make('period_date')->label('Ngày')->date('d/m/Y')->sortable(),
                TextColumn::make('cost_usd')->label('Chi phí')->money('USD')->sortable(),
                TextColumn::make('clicks')->label('Clicks')->numeric(),
                TextColumn::make('impressions')->label('Số lượt hiển thị')->numeric(),
                TextColumn::make('avg_cpc')->label('CPC Tr.bình')->numeric(decimalPlaces: 2),
                TextColumn::make('source')->label('Nguồn')->badge(),
            ])
            ->filters([
                SelectFilter::make('store_id')->label('Store')->relationship('store', 'name')->searchable()->preload(),
                SelectFilter::make('source')->label('Nguồn')->options(AdCostSource::class),
            ])
            ->defaultSort('period_date', 'desc')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAdCosts::route('/'),
            'create' => Pages\CreateAdCost::route('/create'),
            'edit' => Pages\EditAdCost::route('/{record}/edit'),
        ];
    }
}
