<?php

namespace App\Models\Scopes;

use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class OwnerScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $personal = method_exists($model, 'isPersonalToOwner') && $model::isPersonalToOwner();

        if (! $personal && Tenancy::viewsAll()) {
            return;
        }

        $userId = Tenancy::id();

        if ($userId === null) {
            // Migrations, seeders and tinker run without an owner; everything else sees nothing.
            if (app()->runningInConsole()) {
                return;
            }

            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->qualifyColumn('user_id'), $userId);
    }
}
