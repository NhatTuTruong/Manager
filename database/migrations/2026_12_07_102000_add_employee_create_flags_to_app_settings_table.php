<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_settings', function (Blueprint $table): void {
            $table->boolean('employees_can_create_commissions')->default(true)->after('employees_can_create_stores');
            $table->boolean('employees_can_create_payments')->default(true)->after('employees_can_create_commissions');
            $table->boolean('employees_can_create_ad_costs')->default(true)->after('employees_can_create_payments');
        });
    }

    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'employees_can_create_commissions',
                'employees_can_create_payments',
                'employees_can_create_ad_costs',
            ]);
        });
    }
};
