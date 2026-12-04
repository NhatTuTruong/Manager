<?php

namespace App\Support;

use Filament\Tables\Columns\TextColumn;

final class StoreNameDisplay
{
    public const MAX_LENGTH = 25;

    public static function shorten(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        if (mb_strlen($name) <= self::MAX_LENGTH) {
            return $name;
        }

        return mb_substr($name, 0, self::MAX_LENGTH - mb_strlen('...')).'...';
    }

    public static function tooltip(mixed $state): ?string
    {
        if (! is_string($state) || mb_strlen($state) <= self::MAX_LENGTH) {
            return null;
        }

        return $state;
    }

    public static function column(TextColumn $column): TextColumn
    {
        return $column
            ->formatStateUsing(fn (mixed $state): mixed => is_string($state) ? self::shorten($state) : $state)
            ->tooltip(fn (mixed $state): ?string => self::tooltip($state));
    }
}
