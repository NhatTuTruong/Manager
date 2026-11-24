<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gmail_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('name')->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('last_error')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::table('email_logs', function (Blueprint $table) {
            $table->foreignId('gmail_account_id')->nullable()->after('email_template_id')->constrained()->nullOnDelete();
            $table->string('from_email')->nullable()->after('to_email');
            $table->string('provider')->default('mail')->after('from_email');
            $table->string('trigger')->default('manual')->after('provider');
            $table->string('gmail_message_id')->nullable()->after('error_message');
            $table->unsignedSmallInteger('attempt_count')->default(0)->after('gmail_message_id');
        });
    }

    public function down(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('gmail_account_id');
            $table->dropColumn([
                'from_email',
                'provider',
                'trigger',
                'gmail_message_id',
                'attempt_count',
            ]);
        });

        Schema::dropIfExists('gmail_accounts');
    }
};
