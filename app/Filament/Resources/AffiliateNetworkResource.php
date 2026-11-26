<?php

namespace App\Filament\Resources;

use App\Enums\NavGroup;
use App\Filament\Concerns\RestrictsDataManagement;
use App\Filament\Resources\AffiliateNetworkResource\Pages;
use App\Models\AffiliateNetwork;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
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

class AffiliateNetworkResource extends Resource
{
    use RestrictsDataManagement;

    protected static ?string $model = AffiliateNetwork::class;

    protected static ?string $permissionKey = 'affiliate_networks';

    protected static ?string $navigationLabel = 'Mạng lưới Affiliate';

    protected static ?string $modelLabel = 'mạng lưới Affiliate';

    protected static ?string $pluralModelLabel = 'mạng lưới Affiliate';

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Affiliate;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin mạng lưới')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Tên')->required()->maxLength(255),
                    TextInput::make('website')->label('Website')->url()->maxLength(255),
                    TextInput::make('login_url')->label('URL đăng nhập')->url()->maxLength(255)->columnSpanFull(),
                    Textarea::make('notes')->label('Ghi chú')->rows(4)->columnSpanFull(),
                    Toggle::make('is_active')->label('Đang hoạt động')->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Tên')->searchable()->sortable(),
                TextColumn::make('website')->label('Website')->toggleable(),
                TextColumn::make('stores_count')->counts('stores')->label('Số Store'),
                IconColumn::make('is_active')->boolean()->label('Đang hoạt động'),
                TextColumn::make('updated_at')->label('Cập nhật')->dateTime('d/m/Y')->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (): bool => static::userCanManageData()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->visible(fn (): bool => static::userCanManageData()),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAffiliateNetworks::route('/'),
            'create' => Pages\CreateAffiliateNetwork::route('/create'),
            'edit' => Pages\EditAffiliateNetwork::route('/{record}/edit'),
        ];
    }
}
