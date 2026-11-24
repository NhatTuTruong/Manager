<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('google_ads_accounts', function (Blueprint $table) {
            $table->boolean('auto_sync_enabled')->default(false);
            $table->text('last_sync_error')->nullable();
        });

        Schema::table('gmail_accounts', function (Blueprint $table) {
            $table->unsignedBigInteger('ads_imap_last_uid')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('google_ads_accounts', function (Blueprint $table) {
            $table->dropColumn(['auto_sync_enabled', 'last_sync_error']);
        });

        Schema::table('gmail_accounts', function (Blueprint $table) {
            $table->dropColumn('ads_imap_last_uid');
        });
    }
};
