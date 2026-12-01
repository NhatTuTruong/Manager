<?php

namespace App\Support;

use App\Models\AppSetting;
use App\Models\User;

final class TableUserDisplay
{
    public const MAX_AVATARS = 3;

    private static ?bool $showAvatars = null;

    public static function showAvatars(): bool
    {
        return self::$showAvatars ??= (bool) (AppSetting::current()->show_table_avatars ?? true);
    }

    public static function flush(): void
    {
        self::$showAvatars = null;
    }

    /**
     * @return array{id: int, name: string, avatar_url: string|null, initials: string}|null
     */
    public static function payload(?User $user): ?array
    {
        if (! $user instanceof User) {
            return null;
        }

        return self::fromAttributes((int) $user->getKey(), (string) $user->name, $user->avatar_path);
    }

    /**
     * @return array{id: int, name: string, avatar_url: string|null, initials: string}
     */
    public static function fromAttributes(int $id, string $name, ?string $avatarPath): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'avatar_url' => filled($avatarPath) ? '/storage/'.$avatarPath : null,
            'initials' => self::initials($name),
        ];
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $letters = collect($parts)
            ->filter()
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->take(2)
            ->implode('');

        return $letters !== '' ? $letters : '?';
    }
}
