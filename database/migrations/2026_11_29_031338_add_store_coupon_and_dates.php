<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table): void {
            $table->string('coupon_website')->nullable()->after('website');
            $table->string('coupon_url', 2048)->nullable()->after('coupon_website');
            $table->date('registered_at')->nullable()->after('registration_email');
            $table->date('ads_started_at')->nullable()->after('has_running_ads');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table): void {
            $table->dropColumn(['coupon_website', 'coupon_url', 'registered_at', 'ads_started_at']);
        });
    }
};
