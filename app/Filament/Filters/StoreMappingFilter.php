<?php

namespace App\Filament\Filters;

use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filters records by whether they are linked to a Store (default: linked only).
 */
class StoreMappingFilter
{
    public const MAPPED = 'mapped';

    public const UNMAPPED = 'unmapped';

    public const ALL = 'all';

    public static function make(string $column = 'store_id'): SelectFilter
    {
        return SelectFilter::make('store_mapping')
            ->label('Gắn Store')
            ->options([
                self::MAPPED => 'Đã gắn Store',
                self::UNMAPPED => 'Chưa gắn Store',
                self::ALL => 'Tất cả',
            ])
            ->default(self::MAPPED)
            ->selectablePlaceholder(false)
            ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? self::MAPPED) {
                self::UNMAPPED => $query->whereNull($column),
                self::ALL => $query,
                default => $query->whereNotNull($column),
            });
    }
}
