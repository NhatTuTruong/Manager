<?php

namespace App\Support;

use App\Models\User;
use App\Services\CurrencyConverter;
use Illuminate\Support\Facades\Auth;

/**
 * Resolves whose data the current request, command or webhook is working on.
 *
 * - Logged-in users only see their own records.
 * - Admins see every user's records (except personal settings), unless code
 *   explicitly runs "as" a specific owner.
 * - Console commands and webhooks have no logged-in user, so they must wrap
 *   their work in runAs() / forEachUser().
 */
final class Tenancy
{
    private static ?int $override = null;

    public static function id(): ?int
    {
        if (self::$override !== null) {
            return self::$override;
        }

        $id = Auth::id();

        return $id === null ? null : (int) $id;
    }

    public static function isOverridden(): bool
    {
        return self::$override !== null;
    }

    /** True when the current viewer is an admin browsing everyone's data. */
    public static function viewsAll(): bool
    {
        if (self::$override !== null) {
            return false;
        }

        $user = Auth::user();

        return $user instanceof User && $user->isAdmin();
    }

    /**
     * Run the callback with every owned model scoped to the given user.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function runAs(User|int|null $user, callable $callback): mixed
    {
        $userId = $user instanceof User ? (int) $user->getKey() : $user;

        if ($userId === null) {
            return $callback();
        }

        $previous = self::$override;
        self::$override = (int) $userId;
        app()->forgetInstance(CurrencyConverter::class);

        try {
            return $callback();
        } finally {
            self::$override = $previous;
            app()->forgetInstance(CurrencyConverter::class);
        }
    }

    /**
     * Run the callback limited to the current user's own records, even for an admin.
     * Use it around writes that look records up (imports, syncs) so an admin never
     * matches or changes another user's data by accident.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function ownOnly(callable $callback): mixed
    {
        return self::runAs(self::id(), $callback);
    }

    /** @param callable(User): mixed $callback */
    public static function forEachUser(callable $callback): void
    {
        User::query()->orderBy('id')->each(
            fn (User $user) => self::runAs($user, fn () => $callback($user)),
        );
    }
}
