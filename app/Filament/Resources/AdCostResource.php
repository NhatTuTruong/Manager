<?php

namespace App\Filament\Resources;

use App\Enums\AdCostSource;
use App\Enums\NavGroup;
use App\Filament\Concerns\AppliesAccountTablePageSize;
use App\Filament\Concerns\RestrictsDataManagement;
use App\Filament\Filters\StoreMappingFilter;
use App\Filament\Resources\AdCostResource\Pages;
use App\Models\AdCost;
use App\Models\Currency;
use App\Models\GoogleAdsAccount;
use App\Services\AdCostArchiveService;
use App\Services\CurrencyConverter;
use App\Services\FinanceMonthService;
use App\Support\Money;
use App\Support\StoreNameDisplay;
use BackedEnum;
use Closure;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AdCostResource extends Resource
{
    use AppliesAccountTablePageSize;
    use RestrictsDataManagement;

    protected static ?string $model = AdCost::class;

    protected static ?string $permissionKey = 'ad_costs';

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
                DatePicker::make('period_date')->label('Ngày')->required()->native(false)->displayFormat('d/m/Y')->default(now())
                    ->rule(fn (): Closure => app(FinanceMonthService::class)->closedMonthRule(
                        fn (string $month): bool => app(AdCostArchiveService::class)->isClosed($month),
                    )),
                Select::make('source')->label('Nguồn')->options(AdCostSource::class)->default(AdCostSource::Manual),
                TextInput::make('cost')->label('Chi phí')->numeric()->required()->prefix('$'),
                Select::make('currency')->label('Tiền tệ')->options(Currency::STORE_OPTIONS)->default('USD')->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (! app(CurrencyConverter::class)->hasRate((string) $value)) {
                        $fail('Chưa có tỷ giá '.$value.'.');
                    }
                }),
                TextInput::make('impressions')->label('Số lượt hiển thị')->numeric()->default(0),
                TextInput::make('clicks')->label('Clicks')->numeric()->default(0),
                TextInput::make('avg_cpc')->label('CPC Tr.bình')->numeric()->default(null),
                TextInput::make('conversion_value')->label('Conversion Value')->numeric()->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return static::applyAccountTablePageSize($table)
            ->columns([
                StoreNameDisplay::column(TextColumn::make('store.name')->label('Store')->searchable()->sortable()),
                TextColumn::make('campaign.account.name')->label('Tài khoản Google Ads')->placeholder('—')->searchable(),
                TextColumn::make('campaign.name')->label('Campaign')->placeholder('—'),
                TextColumn::make('period_date')->label('Ngày')->date('d/m/Y')->sortable(),
                TextColumn::make('cost_usd')->label('Chi phí')->formatStateUsing(Money::formatter())->sortable()
                    ->summarize(Sum::make('total')->label('Tổng')->formatStateUsing(Money::formatter())),
                TextColumn::make('conversion_value_usd')->label('Giá trị chuyển đổi')->formatStateUsing(Money::formatter())->toggleable(),
                TextColumn::make('clicks')->label('Clicks')->numeric()
                    ->summarize(Sum::make('total')->label('Tổng')->numeric(decimalPlaces: 0)),
                TextColumn::make('impressions')->label('Số lượt hiển thị')->numeric()
                    ->summarize(Sum::make('total')->label('Tổng')->numeric(decimalPlaces: 0)),
                TextColumn::make('avg_cpc')->label('CPC Tr.bình')->formatStateUsing(Money::currencyFormatter()),
                TextColumn::make('source')->label('Nguồn')->badge(),
            ])
            ->filters([
                SelectFilter::make('store_id')->label('Store')->relationship('store', 'name')->searchable()->preload(),
                SelectFilter::make('google_ads_account_id')
                    ->label('Tài khoản Google Ads')
                    ->options(fn (): array => GoogleAdsAccount::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null)
                        ? $query
                        : $query->whereHas('campaign', fn (Builder $campaign): Builder => $campaign->where('google_ads_account_id', $data['value']))),
                SelectFilter::make('google_ads_campaign_id')->label('Chiến Dịch')->relationship('campaign', 'name')->searchable()->preload(),
                SelectFilter::make('source')->label('Nguồn')->options(AdCostSource::class),
                StoreMappingFilter::make(),
            ])
            ->defaultSort('period_date', 'desc')
            ->recordActions([
                EditAction::make()
                    ->disabled(fn (AdCost $record): bool => $record->isMonthClosed())
                    ->tooltip(fn (AdCost $record): ?string => $record->isMonthClosed() ? 'Tháng đã chốt, hãy mở lại để chỉnh sửa.' : null),
                DeleteAction::make()
                    ->disabled(fn (AdCost $record): bool => $record->isMonthClosed())
                    ->tooltip(fn (AdCost $record): ?string => $record->isMonthClosed() ? 'Tháng đã chốt, hãy mở lại để xóa.' : null),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('deleteSelected')
                        ->label('Xóa đã chọn')
                        ->visible(fn (): bool => static::userCanManageData())
                        ->icon(Heroicon::OutlinedTrash)
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            $openRecords = $records->filter(fn (AdCost $record): bool => ! $record->isMonthClosed());
                            $closedCount = $records->count() - $openRecords->count();

                            $openRecords->each->delete();

                            Notification::make()
                                ->title($closedCount > 0
                                    ? "Đã xóa {$openRecords->count()} dòng; bỏ qua {$closedCount} dòng thuộc tháng đã chốt."
                                    : "Đã xóa {$openRecords->count()} dòng.")
                                ->success()
                                ->send();
                        }),
                ]),
            ]);
    }

    public static function canCreate(): bool
    {
        return static::allowsEmployeeCreate('employees_can_create_ad_costs');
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
