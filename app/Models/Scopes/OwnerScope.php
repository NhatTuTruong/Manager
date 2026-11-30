<?php

namespace App\Models\Scopes;

use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Schema;

class OwnerScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $userId = Tenancy::id();

        if ($userId === null) {
            // Migrations, seeders and tinker run without an owner; everything else sees nothing.
            if (app()->runningInConsole()) {
                return;
            }

            $builder->whereRaw('1 = 0');

            return;
        }

        // Model personal (Cài đặt, Tiền tệ, Gmail) vẫn riêng từng user.
        $personal = method_exists($model, 'isPersonalToOwner') && $model::isPersonalToOwner();

        if ($personal) {
            $builder->where($model->qualifyColumn('user_id'), $userId);

            return;
        }

        // Admin thấy toàn bộ. Nhân viên chỉ thấy bản ghi trên Store được phân công.
        if (Tenancy::viewsAll()) {
            return;
        }

        if ($model instanceof \App\Models\GoogleAdsAccount) {
            $builder->where($model->qualifyColumn('user_id'), $userId);

            return;
        }

        if ($model instanceof \App\Models\GoogleAdsCampaign) {
            $builder->whereHas('account', fn (Builder $accounts): Builder => $accounts->where('google_ads_accounts.user_id', $userId));

            return;
        }

        if ($model instanceof \App\Models\AdCost) {
            $builder->where(function (Builder $costs) use ($model, $userId): void {
                $costs->whereHas('campaign.account', fn (Builder $accounts): Builder => $accounts->where('google_ads_accounts.user_id', $userId))
                    ->orWhere(function (Builder $manual) use ($model, $userId): void {
                        $manual->whereNull($model->qualifyColumn('google_ads_campaign_id'))
                            ->where($model->qualifyColumn('user_id'), $userId);
                    });
            });

            return;
        }

        $storeIds = Tenancy::assignedStoreIds($userId);

        $table = $model->getTable();
        $storeColumn = $table === 'stores' ? $model->qualifyColumn('id') : $model->qualifyColumn('store_id');

        if ($table === 'stores') {
            $builder->whereIn($storeColumn, $storeIds === [] ? [-1] : $storeIds);

            return;
        }

        // Model có store_id trực tiếp (commission, payment, ad_cost, contact, email_log...)
        // chỉ hiện bản ghi thuộc Store được phân công. Model không gắn Store (mạng lưới,
        // chiến dịch Ads không gắn Store...) vẫn hiển thị chung.
        try {
            $columns = Schema::getColumnListing($table);
        } catch (\Throwable) {
            return;
        }

        if (in_array('store_id', $columns, true)) {
            $builder->whereIn($storeColumn, $storeIds === [] ? [-1] : $storeIds);
        }
    }
}
