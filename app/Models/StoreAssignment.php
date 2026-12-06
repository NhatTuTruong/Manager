<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAssignee;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class StoreAssignment extends Model
{
    use BelongsToAssignee, SoftDeletes;

    protected $fillable = [
        'assignee_user_id',
        'store_id',
        'assigned_at',
        'handed_over_at',
        'is_active',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'date',
            'handed_over_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public static function statusIsActive(mixed $value): bool
    {
        if ($value === true || $value === 1 || $value === '1') {
            return true;
        }

        return false;
    }

    /**
     * Nhân viên (Quản lý) tự tạo hoặc nhập Store thì gắn phân công để họ thấy Store ngay.
     * Admin không cần phân công vì nhìn được toàn bộ.
     */
    public static function assignToCurrentUser(Store $store): void
    {
        $userId = Tenancy::id();

        if ($userId === null) {
            return;
        }

        $user = User::query()->whereKey($userId)->first();

        if (! $user instanceof User || $user->isAdmin()) {
            return;
        }

        static::query()->updateOrCreate(
            [
                'store_id' => $store->getKey(),
                'assignee_user_id' => $userId,
            ],
            [
                'assigned_at' => now()->toDateString(),
                'is_active' => true,
                'handed_over_at' => null,
            ],
        );
    }
}
