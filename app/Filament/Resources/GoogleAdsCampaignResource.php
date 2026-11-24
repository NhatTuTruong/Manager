<?php

namespace App\Filament\Resources;

use App\Enums\NavGroup;
use App\Filament\Resources\GoogleAdsCampaignResource\Pages;
use App\Models\GoogleAdsCampaign;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class GoogleAdsCampaignResource extends Resource
{
    protected static ?string $model = GoogleAdsCampaign::class;

    protected static ?string $navigationLabel = 'Campaign';

    protected static ?string $modelLabel = 'Campaign';

    protected static ?string $pluralModelLabel = 'Campaign';

    protected static ?string $navigationParentItem = 'Google Ads';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Advertising;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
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
                    TextInput::make('allocation_percent')
                        ->label('Tỷ lệ phân bổ')
                        ->numeric()
                        ->default(100)
                        ->suffix('%')
                        ->helperText('Dùng khi nhiều Campaign chung một Store, tổng nên = 100%.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Tên Campaign')->searchable(),
                TextColumn::make('account.name')->label('Tài khoản Google Ads'),
                TextColumn::make('store.name')->label('Store')->placeholder('Chưa gắn Store')->badge(),
                TextColumn::make('allocation_percent')->label('Tỷ lệ phân bổ')->suffix('%'),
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
                Filter::make('unmapped')
                    ->label('Chưa gắn Store')
                    ->query(fn (Builder $query): Builder => $query->whereNull('store_id'))
                    ->toggle(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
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
