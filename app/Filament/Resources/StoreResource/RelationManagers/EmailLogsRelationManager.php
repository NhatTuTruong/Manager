<?php

namespace App\Filament\Resources\StoreResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EmailLogsRelationManager extends RelationManager
{
    protected static string $relationship = 'emailLogs';

    protected static ?string $title = 'Lịch sử email';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sent_at')->label('Đã gửi lúc')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextColumn::make('scheduled_for')->label('Lịch gửi')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextColumn::make('from_email')->label('Từ')->placeholder('—'),
                TextColumn::make('to_email')->label('Người nhận'),
                TextColumn::make('provider')->label('Kênh')->badge(),
                TextColumn::make('subject')->label('Tiêu đề')->limit(40),
                TextColumn::make('status')->label('Trạng thái')->badge(),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
