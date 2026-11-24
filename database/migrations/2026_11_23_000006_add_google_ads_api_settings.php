<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->text('google_ads_developer_token')->nullable();
            $table->string('google_ads_client_id')->nullable();
            $table->text('google_ads_client_secret')->nullable();
            $table->text('google_ads_refresh_token')->nullable();
            $table->string('google_ads_login_customer_id')->nullable();
            $table->string('google_ads_connected_email')->nullable();
            $table->timestamp('google_ads_connected_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn([
                'google_ads_developer_token',
                'google_ads_client_id',
                'google_ads_client_secret',
                'google_ads_refresh_token',
                'google_ads_login_customer_id',
                'google_ads_connected_email',
                'google_ads_connected_at',
            ]);
        });
    }
};
