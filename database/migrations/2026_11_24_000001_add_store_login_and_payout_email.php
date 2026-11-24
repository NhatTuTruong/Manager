<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('login_url')->nullable()->after('affiliate_link');
            $table->string('login_email')->nullable()->after('registration_email');
            $table->string('payment_email')->nullable()->after('payment_method');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn(['login_url', 'login_email', 'payment_email']);
        });
    }
};
