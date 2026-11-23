<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 8)->unique();
            $table->string('name');
            $table->string('symbol', 16)->nullable();
            $table->decimal('usd_rate', 18, 8)->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->decimal('loss_warning_usd', 12, 2)->default(50);
            $table->decimal('loss_stop_usd', 12, 2)->default(100);
            $table->decimal('roi_scale_up_percent', 8, 2)->default(50);
            $table->unsignedInteger('no_order_warning_days')->default(30);
            $table->string('base_currency', 8)->default('USD');
            $table->json('reminder_days')->nullable();
            $table->boolean('auto_reminders_enabled')->default(false);
            $table->timestamps();
        });

        Schema::create('affiliate_networks', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('website')->nullable();
            $table->string('login_url')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('website')->nullable();
            $table->text('affiliate_link')->nullable();
            $table->foreignId('affiliate_network_id')->nullable()->constrained()->nullOnDelete();
            $table->string('registration_email')->nullable();
            $table->string('login_username')->nullable();
            $table->text('login_password')->nullable();
            $table->decimal('commission_rate', 8, 2)->nullable();
            $table->unsignedInteger('payment_term_days')->nullable();
            $table->string('currency', 8)->default('USD');
            $table->string('status')->default('active');
            $table->string('evaluation_status')->nullable();
            $table->string('payment_method')->nullable();
            $table->date('next_payment_date')->nullable();
            $table->date('last_payment_date')->nullable();
            $table->date('first_order_at')->nullable();
            $table->date('last_order_at')->nullable();
            $table->boolean('has_running_ads')->default(false);
            $table->boolean('auto_reminder_enabled')->default(false);
            $table->unsignedTinyInteger('reminder_day_1')->nullable();
            $table->unsignedTinyInteger('reminder_day_2')->nullable();
            $table->boolean('account_locked')->default(false);
            $table->boolean('affiliate_link_changed')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'evaluation_status']);
            $table->index('affiliate_network_id');
            $table->index('next_payment_date');
        });

        Schema::create('store_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('name')->nullable();
            $table->string('email');
            $table->timestamps();
        });

        Schema::create('commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->date('occurred_on');
            $table->string('period_month', 7)->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 8)->default('USD');
            $table->decimal('amount_usd', 12, 2);
            $table->string('status')->default('pending');
            $table->string('order_reference')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'occurred_on']);
            $table->index(['store_id', 'status']);
            $table->index('period_month');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->date('paid_on');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 8)->default('USD');
            $table->decimal('amount_usd', 12, 2);
            $table->string('method')->nullable();
            $table->string('reference')->nullable();
            $table->string('receipt_path')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'paid_on']);
        });

        Schema::create('google_ads_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('customer_id')->nullable();
            $table->text('refresh_token')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('google_ads_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('google_ads_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_campaign_id')->nullable();
            $table->string('name');
            $table->string('status')->default('enabled');
            $table->decimal('allocation_percent', 5, 2)->default(100);
            $table->timestamps();

            $table->index(['store_id', 'google_ads_account_id']);
        });

        Schema::create('ad_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('google_ads_campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->date('period_date');
            $table->string('period_month', 7);
            $table->string('source')->default('manual');
            $table->decimal('cost', 12, 2);
            $table->string('currency', 8)->default('USD');
            $table->decimal('cost_usd', 12, 2);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->unsignedInteger('conversions')->default(0);
            $table->decimal('conversion_value', 12, 2)->default(0);
            $table->decimal('ctr', 8, 4)->nullable();
            $table->decimal('avg_cpc', 12, 4)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'period_month']);
            $table->index(['store_id', 'period_date']);
        });

        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type')->default('payment_reminder');
            $table->string('subject');
            $table->longText('body');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('email_template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('to_email');
            $table->string('subject');
            $table->longText('body');
            $table->string('status')->default('draft');
            $table->timestamp('scheduled_for')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('email_templates');
        Schema::dropIfExists('ad_costs');
        Schema::dropIfExists('google_ads_campaigns');
        Schema::dropIfExists('google_ads_accounts');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('commissions');
        Schema::dropIfExists('store_contacts');
        Schema::dropIfExists('stores');
        Schema::dropIfExists('affiliate_networks');
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('currencies');
    }
};
