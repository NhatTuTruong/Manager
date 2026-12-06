<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Scopes\AssigneeScope;
use App\Models\StoreAssignment;
use App\Models\User;
use App\Services\CurrencyConverter;
use Illuminate\Support\Facades\Auth;

/**
 * Resolves whose data the current request, command or webhook is working on.
 *
 * - Workspace chung cho dữ liệu kinh doanh, nhưng nhân viên (mọi role trừ admin)
 *   chỉ thấy Store được phân công cho mình (xem assignedStoreIds()).
 * - Admin thấy toàn bộ dữ liệu (kể cả khi chạy runAs() với id của admin).
 * - Personal models (Cài đặt, Tiền tệ, Gmail) vẫn riêng từng user.
 * - Console commands and webhooks have no logged-in user, so they must wrap
 *   their work in runAs() / forEachUser().
 */
final class Tenancy
{
    private static ?int $override = null;

    /** @var array<int, bool> */
    private static array $adminIds = [];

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
            $override = self::$override;

            if (isset(self::$adminIds[$override])) {
                return self::$adminIds[$override];
            }

            return self::$adminIds[$override] = (bool) User::query()->whereKey($override)->where('role', UserRole::Admin)->exists();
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

    /**
     * Store mà user hiện tại được phép làm việc. Admin thấy tất cả (null = không
     * giới hạn); nhân viên chỉ thấy các Store đang được phân công cho mình.
     *
     * @return list<int>|null
     */
    public static function assignedStoreIds(?int $userId = null): ?array
    {
        $userId ??= self::id();

        if ($userId === null) {
            return null;
        }

        $user = $userId === Auth::id() ? Auth::user() : User::query()->whereKey($userId)->first();

        if ($user instanceof User && $user->isAdmin()) {
            return null;
        }

        // Không dùng AssigneeScope ở đây để tránh vòng lặp: bảng phân công luôn đọc
        // trực tiếp, nhân viên chưa được phân công Store nào thấy danh sách trống.
        return StoreAssignment::query()->withoutGlobalScope(AssigneeScope::class)
            ->where('assignee_user_id', $userId)
            ->where('is_active', true)
            ->pluck('store_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
