<?php

namespace App\Filament\Resources;

use App\Enums\EmailLogStatus;
use App\Enums\NavGroup;
use App\Filament\Resources\EmailLogResource\Pages;
use App\Models\EmailLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class EmailLogResource extends Resource
{
    protected static ?string $model = EmailLog::class;

    protected static ?string $navigationLabel = 'Lịch sử email';

    protected static ?string $modelLabel = 'email';

    protected static ?string $pluralModelLabel = 'email';

    protected static ?string $navigationParentItem = 'Tự động hóa Gmail';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Automation;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('store.name')->label('Store')->placeholder('—'),
                TextColumn::make('to_email')->label('Người nhận')->searchable(),
                TextColumn::make('subject')->label('Tiêu đề')->limit(40)->searchable(),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('sent_at')->label('Đã gửi lúc')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextColumn::make('error_message')->label('Lỗi')->limit(30)->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(EmailLogStatus::class),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmailLogs::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
