<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_settings', function (Blueprint $table): void {
            $table->decimal('ads_spend_warning_usd', 12, 2)->default(10);
            $table->decimal('ads_spend_warning_vnd', 14, 2)->default(250000);
            $table->unsignedInteger('pending_commission_overdue_days')->default(14);
            $table->time('reminder_send_time')->default('08:00:00');
        });
    }

    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'ads_spend_warning_usd',
                'ads_spend_warning_vnd',
                'pending_commission_overdue_days',
                'reminder_send_time',
            ]);
        });
    }
};
