<?php

namespace App\Models\Scopes;

use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * HR trong workspace chung: admin thấy toàn bộ; nhân viên (mọi role khác admin)
 * chỉ thấy Lịch làm việc, Công việc, Phân công, Báo cáo giao cho chính mình.
 */
class AssigneeScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $userId = Tenancy::id();

        if ($userId === null) {
            if (app()->runningInConsole()) {
                return;
            }

            $builder->whereRaw('1 = 0');

            return;
        }

        if (Tenancy::viewsAll()) {
            return;
        }

        $builder->where($model->qualifyColumn('assignee_user_id'), $userId);
    }
}
