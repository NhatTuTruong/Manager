<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('google_ads_campaigns', function (Blueprint $table) {
            $table->unique(['google_ads_account_id', 'external_campaign_id'], 'ads_campaigns_account_external_unique');
        });

        Schema::table('ad_costs', function (Blueprint $table) {
            $table->unique(['google_ads_campaign_id', 'period_date'], 'ad_costs_campaign_date_unique');
        });
    }

    public function down(): void
    {
        Schema::table('ad_costs', function (Blueprint $table) {
            $table->dropUnique('ad_costs_campaign_date_unique');
        });

        Schema::table('google_ads_campaigns', function (Blueprint $table) {
            $table->dropUnique('ads_campaigns_account_external_unique');
        });
    }
};
