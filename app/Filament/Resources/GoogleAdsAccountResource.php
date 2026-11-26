<?php

namespace App\Filament\Resources;

use App\Enums\NavGroup;
use App\Filament\Concerns\RestrictsDataManagement;
use App\Filament\Resources\GoogleAdsAccountResource\Pages;
use App\Models\GoogleAdsAccount;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class GoogleAdsAccountResource extends Resource
{
    use RestrictsDataManagement;

    protected static ?string $model = GoogleAdsAccount::class;

    protected static ?string $permissionKey = 'google_ads_accounts';
    protected static ?string $navigationLabel = 'Google Ads';

    protected static ?string $modelLabel = 'tài khoản Google Ads';

    protected static ?string $pluralModelLabel = 'tài khoản Google Ads';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Advertising;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Tài khoản Google Ads')
                ->description('Customer ID nằm ở góc trên Google Ads (123-456-7890). Bật nhận dữ liệu để lưu chiến dịch và chi phí khi Google Ads Script gửi về.')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Tên tài khoản')->required(),
                    TextInput::make('customer_id')
                        ->label('Customer ID')
                        ->helperText('Google Ads → click tên tài khoản góc trên. Ví dụ 123-456-7890.')
                        ->required(fn (Get $get): bool => (bool) $get('auto_sync_enabled')),
                    Toggle::make('is_active')->label('Đang hoạt động')->default(true),
                    Toggle::make('auto_sync_enabled')
                        ->label('Nhận dữ liệu từ Script')
                        ->helperText('Tắt để bỏ qua dữ liệu Script gửi về. Dữ liệu đã lưu không bị xóa.'),
                    Textarea::make('notes')->label('Ghi chú')->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Tên tài khoản')->searchable(),
                TextColumn::make('customer_id')->label('Customer ID'),
                TextColumn::make('campaigns_count')->counts('campaigns')->label('Campaign'),
                IconColumn::make('is_active')->boolean()->label('Đang hoạt động'),
                ToggleColumn::make('auto_sync_enabled')
                    ->label('Nhận dữ liệu từ Script')
                    ->disabled(fn (GoogleAdsAccount $record): bool => blank($record->customer_id)
                        || ! static::userCanManageData()),
                TextColumn::make('last_synced_at')->label('Đồng bộ lần cuối')->dateTime('d/m/Y H:i')->placeholder('Chưa đồng bộ'),
                TextColumn::make('last_sync_error')->label('Lỗi đồng bộ')->limit(40)->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordUrl(fn (GoogleAdsAccount $record): string => GoogleAdsCampaignResource::getUrl('index', [
                'filters' => ['google_ads_account_id' => ['value' => $record->getKey()]],
            ]))
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (): bool => static::userCanManageData()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('enableAutoSync')
                        ->label('Bật nhận dữ liệu từ Script')
                        ->visible(fn (): bool => static::userCanManageData())
                        ->icon(Heroicon::OutlinedBolt)
                        ->action(function (Collection $records): void {
                            $updated = 0;

                            $records->each(function (GoogleAdsAccount $record) use (&$updated): void {
                                if (blank($record->customer_id)) {
                                    return;
                                }

                                $record->update(['auto_sync_enabled' => true]);
                                $updated++;
                            });

                            Notification::make()
                                ->title("Đã bật nhận dữ liệu từ Script cho {$updated} tài khoản")
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('disableAutoSync')
                        ->label('Tắt nhận dữ liệu từ Script')
                        ->visible(fn (): bool => static::userCanManageData())
                        ->action(function (Collection $records): void {
                            $records->each->update(['auto_sync_enabled' => false]);

                            Notification::make()->title('Đã tắt nhận dữ liệu từ Script')->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make()->visible(fn (): bool => static::userCanManageData()),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGoogleAdsAccounts::route('/'),
            'create' => Pages\CreateGoogleAdsAccount::route('/create'),
            'edit' => Pages\EditGoogleAdsAccount::route('/{record}/edit'),
        ];
    }
}
