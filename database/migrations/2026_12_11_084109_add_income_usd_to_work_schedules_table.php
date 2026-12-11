<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_schedules', function (Blueprint $table): void {
            $table->decimal('income_usd', 12, 2)->nullable()->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('work_schedules', function (Blueprint $table): void {
            $table->dropColumn('income_usd');
        });
    }
};
