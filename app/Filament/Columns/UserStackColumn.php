<?php

namespace App\Filament\Columns;

use App\Models\User;
use App\Support\TableUserDisplay;
use Filament\Tables\Columns\ViewColumn;
use Illuminate\Database\Eloquent\Model;

class UserStackColumn
{
    public static function make(string $name, string $label = 'Nhân viên'): ViewColumn
    {
        return ViewColumn::make($name)
            ->label($label)
            ->view('filament.tables.user-stack')
            ->placeholder('—');
    }

    public static function assignee(string $name = 'assignee.name', string $label = 'Nhân viên'): ViewColumn
    {
        return self::make($name, $label)
            ->state(function (Model $record): array {
                $user = $record->getAttribute('assignee') ?? $record->assignee ?? null;

                $payload = TableUserDisplay::payload($user instanceof User ? $user : null);

                return $payload === null ? [] : [$payload];
            });
    }
}
