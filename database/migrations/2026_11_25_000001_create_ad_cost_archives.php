<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_cost_months', function (Blueprint $table): void {
            $table->string('month', 7)->primary();
            $table->unsignedInteger('version')->default(0);
            $table->timestamp('closed_at')->nullable();
        });

        Schema::create('ad_cost_archives', function (Blueprint $table): void {
            $table->id();
            $table->string('month', 7)->index();
            $table->unsignedInteger('version')->nullable();
            $table->json('data');
            $table->timestamp('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_cost_archives');
        Schema::dropIfExists('ad_cost_months');
    }
};
