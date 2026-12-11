<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_ads_keywords', function (Blueprint $table) {
            $table->id();
            $table->foreignId('google_ads_campaign_id')->constrained()->cascadeOnDelete();
            $table->string('ad_group_name');
            $table->string('keyword');
            $table->string('match_type', 16);
            $table->string('identity_hash', 64);
            $table->decimal('average_cpc', 14, 6)->nullable();
            $table->string('currency', 3)->default('USD');
            $table->unsignedInteger('clicks')->default(0);
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->timestamps();

            $table->unique(['google_ads_campaign_id', 'identity_hash'], 'google_ads_keywords_identity_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_ads_keywords');
    }
};
