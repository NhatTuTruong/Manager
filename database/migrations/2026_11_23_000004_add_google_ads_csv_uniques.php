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
        // MySQL may use these unique indexes to support the leftmost FK.
        if (Schema::hasIndex('ad_costs', 'ad_costs_campaign_date_unique')) {
            Schema::table('ad_costs', function (Blueprint $table): void {
                $table->dropForeign(['google_ads_campaign_id']);
            });
            Schema::table('ad_costs', function (Blueprint $table): void {
                $table->dropUnique('ad_costs_campaign_date_unique');
                $table->foreign('google_ads_campaign_id')
                    ->references('id')
                    ->on('google_ads_campaigns')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasIndex('google_ads_campaigns', 'ads_campaigns_account_external_unique')) {
            Schema::table('google_ads_campaigns', function (Blueprint $table): void {
                $table->dropForeign(['google_ads_account_id']);
            });
            Schema::table('google_ads_campaigns', function (Blueprint $table): void {
                $table->dropUnique('ads_campaigns_account_external_unique');
                $table->foreign('google_ads_account_id')
                    ->references('id')
                    ->on('google_ads_accounts')
                    ->cascadeOnDelete();
            });
        }
    }
};
