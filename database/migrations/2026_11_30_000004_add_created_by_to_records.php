<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private array $tables = [
        'users', 'affiliate_networks', 'stores', 'store_contacts', 'commissions',
        'payments', 'google_ads_accounts', 'google_ads_campaigns', 'ad_costs',
        'email_templates', 'email_logs', 'gmail_accounts', 'data_imports',
        'work_schedules', 'store_assignments', 'employee_tasks', 'employee_reports',
    ];

    public function up(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->tables) as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('created_by');
            });
        }
    }
};
