<?php

namespace App\Models\Concerns;

use App\Models\Scopes\AssigneeScope;
use App\Models\Scopes\OwnerScope;
use App\Models\Store;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * HR records keep the creator in user_id (for traceability) and may be assigned to
 * another user via assignee_user_id. In the shared workspace every signed-in user
 * sees all HR records; any store can be linked; the assignee must be a real user.
 *
 * @mixin Model
 */
trait BelongsToAssignee
{
    public static function bootBelongsToAssignee(): void
    {
        static::addGlobalScope(new AssigneeScope);

        static::saving(function (Model $model): void {
            $model->assignOwner();
            $model->guardAssigneeReferences();
        });
    }

    public function initializeBelongsToAssignee(): void
    {
        $this->mergeCasts(['user_id' => 'integer', 'assignee_user_id' => 'integer']);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }

    protected function assignOwner(): void
    {
        // Workspace chung: vẫn lưu user_id người tạo (để biết ai tạo), nhưng không
        // chặn liên kết chéo giữa các owner như trước.
        if (! $this->exists && $this->getAttribute('user_id') === null) {
            $this->setAttribute('user_id', $this->inheritedOwnerId() ?? Tenancy::id());
        }
    }

    protected function inheritedOwnerId(): ?int
    {
        $storeId = $this->getAttributes()['store_id'] ?? null;

        if ($storeId === null) {
            return null;
        }

        $owner = Store::withoutGlobalScope(OwnerScope::class)->whereKey($storeId)->value('user_id');

        return $owner === null ? null : (int) $owner;
    }

    protected function guardAssigneeReferences(): void
    {
        $attributes = $this->getAttributes();

        // Workspace chung: store nào cũng dùng được, chỉ kiểm tra assignee hợp lệ.
        if (! array_key_exists('assignee_user_id', $attributes) || $attributes['assignee_user_id'] === null) {
            return;
        }

        $assignee = User::query()->whereKey($attributes['assignee_user_id'])->first();

        if (! $assignee) {
            throw ValidationException::withMessages([
                'assignee_user_id' => 'Nhân viên không tồn tại.',
            ]);
        }

        if ($assignee->isAdmin() && ! Tenancy::viewsAll()) {
            throw ValidationException::withMessages([
                'assignee_user_id' => 'Không thể giao việc cho quản trị viên.',
            ]);
        }
    }
}
