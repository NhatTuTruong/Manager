<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ad_costs', function (Blueprint $table): void {
            $table->decimal('conversion_value_usd', 12, 2)->nullable()->after('conversion_value');
        });

        Schema::table('google_ads_campaigns', function (Blueprint $table): void {
            $table->decimal('budget_amount', 14, 2)->nullable()->after('budget_usd');
            $table->string('budget_currency', 8)->nullable()->after('budget_amount');
        });

        Schema::table('ad_costs', function (Blueprint $table): void {
            $table->dropForeign(['store_id']);
        });

        Schema::table('ad_costs', function (Blueprint $table): void {
            $table->unsignedBigInteger('store_id')->nullable()->change();
            $table->decimal('cost_usd', 12, 2)->nullable()->change();
            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ad_costs', function (Blueprint $table): void {
            $table->dropForeign(['store_id']);
        });

        Schema::table('ad_costs', function (Blueprint $table): void {
            $table->unsignedBigInteger('store_id')->nullable(false)->change();
            $table->decimal('cost_usd', 12, 2)->nullable(false)->change();
            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
            $table->dropColumn('conversion_value_usd');
        });

        Schema::table('google_ads_campaigns', function (Blueprint $table): void {
            $table->dropColumn(['budget_amount', 'budget_currency']);
        });
    }
};
