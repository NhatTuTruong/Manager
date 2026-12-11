<?php

namespace App\Filament\Resources;

use App\Enums\NavGroup;
use App\Filament\Concerns\RestrictsDataManagement;
use App\Filament\Filters\StoreMappingFilter;
use App\Filament\Resources\GoogleAdsCampaignResource\Pages;
use App\Models\GoogleAdsCampaign;
use App\Services\GoogleAdsKeywordReport;
use App\Support\Money;
use App\Support\StoreNameDisplay;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class GoogleAdsCampaignResource extends Resource
{
    use RestrictsDataManagement;

    protected static ?string $model = GoogleAdsCampaign::class;

    protected static ?string $permissionKey = 'google_ads_campaigns';

    protected static ?string $navigationLabel = 'Chiến Dịch';

    protected static ?string $modelLabel = 'Chiến Dịch';

    protected static ?string $pluralModelLabel = 'Chiến Dịch';

    protected static ?string $navigationParentItem = 'Google Ads';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Advertising;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'lg' => 2])
            ->components([
                Section::make('Liên kết Campaign → Store')
                    ->columns(2)
                    ->schema([
                        Select::make('google_ads_account_id')->label('Tài khoản Google Ads')->relationship('account', 'name')->required()->preload(),
                        Select::make('store_id')->label('Store')->relationship('store', 'name')->searchable()->preload(),
                        TextInput::make('name')->label('Tên Campaign')->required(),
                        TextInput::make('external_campaign_id')->label('Campaign ID'),
                        Select::make('status')->label('Trạng thái')->options([
                            'enabled' => 'Đang bật',
                            'paused' => 'Tạm dừng',
                            'removed' => 'Đã xóa',
                        ])->default('enabled'),
                        TextInput::make('budget_usd')
                            ->label('Ngân sách')
                            ->numeric()
                            ->minValue(0)
                            ->helperText('Ngân sách ngày, quy USD.'),
                    ]),
                Section::make('Từ khóa')
                    ->visible(fn (string $operation): bool => $operation === 'edit')
                    ->schema([
                        View::make('filament.forms.campaign-keywords')
                            ->viewData(function (?GoogleAdsCampaign $record): array {
                                if (! $record?->exists) {
                                    return ['keywords' => [], 'period' => '', 'message' => null];
                                }

                                return app(GoogleAdsKeywordReport::class)->forCampaign($record);
                            }),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Tên Campaign')->searchable(),
                TextColumn::make('account.name')->label('Tài khoản Google Ads'),
                StoreNameDisplay::column(TextColumn::make('store.name')->label('Store')->placeholder('Chưa gắn Store')->badge()),
                TextColumn::make('budget_usd')
                    ->label('Ngân sách')
                    ->formatStateUsing(Money::formatter())
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('ad_costs_sum_cost_usd')
                    ->label('Chi phí Ads')
                    ->formatStateUsing(Money::formatter())
                    ->sortable(),
                TextColumn::make('store_campaigns_count')
                    ->label('Số chiến dịch')
                    ->formatStateUsing(fn (mixed $state, GoogleAdsCampaign $record): string => $record->store_id === null
                        ? '—'
                        : (string) (int) $state),
                TextColumn::make('status')->label('Trạng thái')->badge()->formatStateUsing(fn (?string $state): string => match ($state) {
                    'enabled' => 'Đang bật',
                    'paused' => 'Tạm dừng',
                    'removed' => 'Đã xóa',
                    default => $state ?? '—',
                }),
            ])
            ->filters([
                SelectFilter::make('store_id')->label('Store')->relationship('store', 'name'),
                SelectFilter::make('google_ads_account_id')->label('Tài khoản Google Ads')->relationship('account', 'name'),
                StoreMappingFilter::make(),
            ])
            ->recordUrl(fn (GoogleAdsCampaign $record): string => AdCostResource::getUrl('index', [
                'period' => 'all',
                'filters' => ['google_ads_campaign_id' => ['value' => $record->getKey()]],
            ]))
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (): bool => static::userCanManageData()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Xóa hàng loạt')
                        ->visible(fn (): bool => static::userCanManageData()),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGoogleAdsCampaigns::route('/'),
            'create' => Pages\CreateGoogleAdsCampaign::route('/create'),
            'edit' => Pages\EditGoogleAdsCampaign::route('/{record}/edit'),
        ];
    }
}
