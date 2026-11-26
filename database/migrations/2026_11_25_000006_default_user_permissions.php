<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = [
            'stores',
            'affiliate_networks',
            'commissions',
            'payments',
            'google_ads_accounts',
            'google_ads_campaigns',
            'ad_costs',
            'email_templates',
            'email_logs',
            'data_imports',
        ];

        DB::table('users')
            ->whereNull('permissions')
            ->update(['permissions' => json_encode($permissions, JSON_THROW_ON_ERROR)]);
    }

    public function down(): void
    {
        DB::table('users')->update(['permissions' => null]);
    }
};
