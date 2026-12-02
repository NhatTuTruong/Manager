<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every business record now belongs to one user. Existing rows are assigned to the
 * user whose email is in DATA_OWNER_EMAIL (.env); without it, to the first admin.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = [
        'app_settings',
        'currencies',
        'affiliate_networks',
        'stores',
        'store_contacts',
        'commissions',
        'payments',
        'google_ads_accounts',
        'google_ads_campaigns',
        'ad_costs',
        'email_templates',
        'email_logs',
        'gmail_accounts',
        'ad_cost_archives',
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreignId('user_id')->nullable()->after('id')->constrained()->nullOnDelete();
            });
        }

        $ownerId = $this->legacyOwnerId();

        if ($ownerId !== null) {
            foreach ($this->tables as $tableName) {
                DB::table($tableName)->whereNull('user_id')->update(['user_id' => $ownerId]);
            }
        }

        Schema::table('app_settings', function (Blueprint $table): void {
            $table->unique('user_id', 'app_settings_user_unique');
        });

        Schema::table('currencies', function (Blueprint $table): void {
            $table->dropUnique(['code']);
            $table->unique(['user_id', 'code'], 'currencies_user_code_unique');
        });

        Schema::table('gmail_accounts', function (Blueprint $table): void {
            $table->dropUnique(['email']);
            $table->unique(['user_id', 'email'], 'gmail_accounts_user_email_unique');
        });

        $this->rebuildAdCostMonths($ownerId);
    }

    public function down(): void
    {
        $this->restoreLegacyAdCostMonths();

        // MySQL binds the user_id foreign key to these unique indexes (leftmost
        // prefix). Drop the FK first or DROP INDEX fails with error 1553.
        $this->restoreUniqueAfterDroppingUserForeign('gmail_accounts', 'gmail_accounts_user_email_unique', ['email']);
        $this->restoreUniqueAfterDroppingUserForeign('currencies', 'currencies_user_code_unique', ['code']);
        $this->restoreUniqueAfterDroppingUserForeign('app_settings', 'app_settings_user_unique', []);

        foreach (array_reverse($this->tables) as $tableName) {
            if (! Schema::hasColumn($tableName, 'user_id')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('user_id');
            });
        }
    }

    private function legacyOwnerId(): ?int
    {
        $email = trim((string) env('DATA_OWNER_EMAIL', ''));

        $id = ($email !== '' ? DB::table('users')->where('email', $email)->value('id') : null)
            ?? DB::table('users')->where('role', 'admin')->orderBy('id')->value('id')
            ?? DB::table('users')->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** Closing a month is per user, so the key becomes (user_id, month). */
    private function rebuildAdCostMonths(?int $ownerId): void
    {
        Schema::rename('ad_cost_months', 'ad_cost_months_legacy');

        Schema::create('ad_cost_months', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('month', 7);
            $table->unsignedInteger('version')->default(0);
            $table->timestamp('closed_at')->nullable();
            $table->unique(['user_id', 'month'], 'ad_cost_months_user_month_unique');
        });

        DB::table('ad_cost_months_legacy')->orderBy('month')->each(function (object $row) use ($ownerId): void {
            DB::table('ad_cost_months')->insert([
                'user_id' => $ownerId,
                'month' => $row->month,
                'version' => $row->version,
                'closed_at' => $row->closed_at,
            ]);
        });

        Schema::drop('ad_cost_months_legacy');
    }

    private function restoreLegacyAdCostMonths(): void
    {
        if (! Schema::hasTable('ad_cost_months') || ! Schema::hasColumn('ad_cost_months', 'user_id')) {
            return;
        }

        Schema::rename('ad_cost_months', 'ad_cost_months_owned');
        Schema::create('ad_cost_months', function (Blueprint $table): void {
            $table->string('month', 7)->primary();
            $table->unsignedInteger('version')->default(0);
            $table->timestamp('closed_at')->nullable();
        });
        DB::table('ad_cost_months_owned')->orderBy('month')->each(function (object $row): void {
            DB::table('ad_cost_months')->insertOrIgnore([
                'month' => $row->month,
                'version' => $row->version,
                'closed_at' => $row->closed_at,
            ]);
        });
        Schema::drop('ad_cost_months_owned');
    }

    /**
     * @param  list<string>  $uniqueColumns
     */
    private function restoreUniqueAfterDroppingUserForeign(string $tableName, string $uniqueName, array $uniqueColumns): void
    {
        if (! Schema::hasTable($tableName) || ! Schema::hasIndex($tableName, $uniqueName)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->dropForeign(['user_id']);
        });

        Schema::table($tableName, function (Blueprint $table) use ($uniqueName, $uniqueColumns): void {
            $table->dropUnique($uniqueName);

            if ($uniqueColumns !== []) {
                $table->unique($uniqueColumns);
            }
        });

        Schema::table($tableName, function (Blueprint $table): void {
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }
};
