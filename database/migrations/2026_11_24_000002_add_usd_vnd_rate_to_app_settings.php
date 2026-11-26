<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->decimal('usd_vnd_rate', 12, 2)->default(26000);
        });

        $vndToUsd = (float) DB::table('currencies')->where('code', 'VND')->value('usd_rate');

        if ($vndToUsd > 0) {
            DB::table('app_settings')->update(['usd_vnd_rate' => round(1 / $vndToUsd, 2)]);
        }
    }

    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn('usd_vnd_rate');
        });
    }
};
