<?php

namespace App\Models\Concerns;

use App\Support\SoftDeleteCascade;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * After a soft delete, hide the same child rows a database ON DELETE CASCADE used to remove.
 * Restoring brings those children back when they were deleted together with the parent.
 */
trait CascadesSoftDelete
{
    public ?Carbon $cascadeDeletedAt = null;

    public static function bootCascadesSoftDelete(): void
    {
        static::deleted(function (Model $model): void {
            SoftDeleteCascade::afterDelete($model);
        });

        static::restoring(function (Model $model): void {
            if (property_exists($model, 'cascadeDeletedAt')) {
                $model->cascadeDeletedAt = $model->deleted_at instanceof Carbon
                    ? $model->deleted_at
                    : ($model->deleted_at ? Carbon::parse($model->deleted_at) : null);
            }
        });

        static::restored(function (Model $model): void {
            SoftDeleteCascade::afterRestore($model);
        });
    }
}
