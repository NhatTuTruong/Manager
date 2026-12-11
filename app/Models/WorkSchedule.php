<?php

namespace App\Models;

use App\Enums\WorkShift;
use App\Models\Concerns\BelongsToAssignee;
use App\Models\Scopes\AssigneeScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class WorkSchedule extends Model
{
    use BelongsToAssignee, SoftDeletes;

    protected $table = 'work_schedules';

    protected $fillable = [
        'assignee_user_id',
        'work_date',
        'shift',
        'start_time',
        'end_time',
        'income_usd',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'shift' => WorkShift::class,
            'start_time' => 'datetime:H:i',
            'end_time' => 'datetime:H:i',
            'income_usd' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (WorkSchedule $schedule): void {
            if ($schedule->shift !== WorkShift::Custom) {
                $schedule->start_time = null;
                $schedule->end_time = null;
            } elseif (blank($schedule->start_time) || blank($schedule->end_time)) {
                throw ValidationException::withMessages([
                    'start_time' => 'Ca tùy chọn giờ cần nhập giờ bắt đầu và giờ kết thúc.',
                ]);
            } else {
                $start = $schedule->start_time->format('H:i');
                $end = $schedule->end_time->format('H:i');

                if ($end <= $start) {
                    throw ValidationException::withMessages([
                        'end_time' => 'Giờ kết thúc phải sau giờ bắt đầu.',
                    ]);
                }
            }

            if (blank($schedule->income_usd)) {
                $schedule->income_usd = null;
            }

            $schedule->ensureWorkDateIsUnique();
        });
    }

    private function ensureWorkDateIsUnique(): void
    {
        if ($this->user_id === null || $this->assignee_user_id === null || $this->work_date === null) {
            return;
        }

        $date = $this->work_date->toDateString();
        $duplicate = static::query()
            ->withoutGlobalScope(AssigneeScope::class)
            ->where('user_id', $this->user_id)
            ->where('assignee_user_id', $this->assignee_user_id)
            ->whereDate('work_date', $date)
            ->when($this->exists, fn ($query) => $query->whereKeyNot($this->getKey()))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'work_date' => 'Nhân viên này đã có lịch làm việc trong ngày đã chọn.',
            ]);
        }
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }

    public function scopeForMonth(Builder $query, string $periodMonth): Builder
    {
        return $query->where('work_date', '>=', $periodMonth.'-01')
            ->where('work_date', '<', date('Y-m-d', strtotime($periodMonth.'-01 +1 month')));
    }
}
