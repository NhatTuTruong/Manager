<?php

namespace App\Filament\Resources;

use App\Enums\NavGroup;
use App\Filament\Resources\GoogleAdsAccountResource\Pages;
use App\Models\GoogleAdsAccount;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class GoogleAdsAccountResource extends Resource
{
    protected static ?string $model = GoogleAdsAccount::class;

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
                ->description('OAuth Google Ads API sẽ được nối ở Phase 3. Hiện tại có thể khai báo tài khoản và nhập chi phí thủ công.')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Tên tài khoản')->required(),
                    TextInput::make('customer_id')->label('Customer ID'),
                    Toggle::make('is_active')->label('Đang hoạt động')->default(true),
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
                TextColumn::make('last_synced_at')->label('Đồng bộ lần cuối')->dateTime('d/m/Y H:i')->placeholder('Chưa đồng bộ'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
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
