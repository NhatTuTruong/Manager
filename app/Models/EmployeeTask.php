<?php

namespace App\Models;

use App\Enums\EmployeeTaskStatus;
use App\Models\Concerns\BelongsToAssignee;
use App\Models\Concerns\CascadesSoftDelete;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeTask extends Model
{
    use BelongsToAssignee, CascadesSoftDelete, SoftDeletes;

    /** Store ids form gửi lên, chờ ghi vào bảng nối sau khi lưu (không phải cột DB). */
    public ?array $pendingStoreIds = null;

    protected $fillable = [
        'assignee_user_id',
        'assigned_by',
        'store_id',
        'store_ids',
        'title',
        'description',
        'status',
        'due_date',
        'due_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => EmployeeTaskStatus::class,
            'due_date' => 'date',
            'due_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (EmployeeTask $task): void {
            $task->assigned_by ??= Tenancy::id();

            // Giữ 2 cột hạn đồng bộ: form mới ghi due_at, dữ liệu cũ đọc từ due_date.
            if ($task->due_at && ! $task->due_date) {
                $task->due_date = $task->due_at->toDateString();
            } elseif ($task->due_date && ! $task->due_at) {
                $task->due_at = $task->due_date.' 00:00:00';
            }

            if ($task->isDirty('status')) {
                $task->completed_at = $task->status === EmployeeTaskStatus::Done
                    ? ($task->completed_at ?? now())
                    : null;
            }
        });

        // Ghi bảng nối nhiều Store sau khi lưu (form gửi qua thuộc tính tạm store_ids).
        static::saved(function (EmployeeTask $task): void {
            $storeIds = $task->pendingStoreIds;

            if (! is_array($storeIds)) {
                return;
            }

            $task->stores()->sync($storeIds);
            $task->pendingStoreIds = null;

            // Giữ cột store_id cũ trỏ Store đầu tiên để tương thích báo cáo/cột cũ.
            $first = $storeIds === [] ? null : (int) reset($storeIds);

            if ($task->store_id !== $first) {
                $task->forceFill(['store_id' => $first])->saveQuietly();
            }
        });
    }

    public function setStoreIdsAttribute(mixed $storeIds): void
    {
        $ids = $storeIds === null ? [] : (array) $storeIds;

        $this->pendingStoreIds = collect($ids)->map(fn ($id): int => (int) $id)->unique()->values()->all();
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class, 'employee_task_store')
            ->withTimestamps()
            ->wherePivotNull('deleted_at')
            ->orderBy('stores.name');
    }

    /** Việc chưa xong mà đã qua hạn hoàn thành. */
    public function isOverdue(): bool
    {
        return $this->status !== EmployeeTaskStatus::Done
            && $this->due_at !== null
            && $this->due_at->isPast();
    }

    /** Nhãn "Quá hạn X ngày/giờ" hiển thị dưới cột hạn. */
    public function overdueLabel(): ?string
    {
        if (! $this->isOverdue()) {
            return null;
        }

        $diff = $this->due_at->diffForHumans(now(), ['parts' => 1, 'short' => true]);

        return 'Quá hạn '.$diff;
    }

    /** Việc chưa xong mà đã qua hạn hoàn thành. */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('status', '!=', EmployeeTaskStatus::Done)
            ->whereNotNull('due_at')
            ->where('due_at', '<', now());
    }

    /** Việc chưa xong, hạn trong N ngày tới (kể cả đã quá hạn). */
    public function scopeDueSoon(Builder $query, int $days = 3): Builder
    {
        return $query->where('status', '!=', EmployeeTaskStatus::Done)
            ->whereNotNull('due_at')
            ->where('due_at', '<=', now()->addDays($days));
    }
}
