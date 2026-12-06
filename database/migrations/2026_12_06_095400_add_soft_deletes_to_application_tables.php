<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Soft-delete application rows without rewriting them. deleted_at stays null on
 * every existing row, so current queries return the same records. live_key is 1
 * while a row is active and null once deleted, which keeps today's unique keys
 * for live rows and still allows the same key to be created again after a delete.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = [
        'users',
        'app_settings',
        'currencies',
        'affiliate_networks',
        'stores',
        'store_contacts',
        'commissions',
        'payments',
        'payment_periods',
        'google_ads_accounts',
        'google_ads_campaigns',
        'ad_costs',
        'email_templates',
        'email_logs',
        'gmail_accounts',
        'data_imports',
        'work_schedules',
        'store_assignments',
        'employee_tasks',
        'employee_task_store',
        'employee_reports',
        'notification_reads',
    ];

    /**
     * Column lists that identify one live row. Index names are read from the database.
     *
     * @var array<string, list<list<string>>>
     */
    private array $uniques = [
        'users' => [['email']],
        'app_settings' => [['user_id']],
        'currencies' => [['user_id', 'code']],
        'gmail_accounts' => [['user_id', 'email']],
        'work_schedules' => [['user_id', 'assignee_user_id', 'work_date']],
        'store_assignments' => [['assignee_user_id', 'store_id']],
        'employee_reports' => [['user_id', 'assignee_user_id', 'period_month']],
        'employee_task_store' => [['employee_task_id', 'store_id']],
        'payment_periods' => [['payment_id', 'period_month']],
        'google_ads_campaigns' => [['google_ads_account_id', 'external_campaign_id']],
        'ad_costs' => [['google_ads_campaign_id', 'period_date']],
        'notification_reads' => [['user_id', 'fingerprint']],
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'deleted_at')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->softDeletes();
            });
        }

        foreach ($this->uniques as $tableName => $indexes) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'live_key')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->unsignedTinyInteger('live_key')
                    ->nullable()
                    ->storedAs('case when deleted_at is null then 1 else null end');
            });

            foreach ($indexes as $columns) {
                $indexName = $this->uniqueIndexName($tableName, $columns);

                if ($indexName === null) {
                    continue;
                }

                $this->replaceUnique($tableName, $indexName, $columns);
            }
        }
    }

    public function down(): void
    {
        foreach ($this->uniques as $tableName => $indexes) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'live_key')) {
                continue;
            }

            foreach ($indexes as $columns) {
                $indexName = $this->uniqueIndexName($tableName, [...$columns, 'live_key']);

                if ($indexName === null) {
                    continue;
                }

                $parked = $this->foreignKeysBlockingIndex($tableName, $indexName);
                $this->dropForeignKeys($tableName, $parked);

                Schema::table($tableName, function (Blueprint $table) use ($indexName, $columns): void {
                    $table->dropUnique($indexName);
                    $table->unique($columns, $indexName);
                });

                $this->restoreForeignKeys($tableName, $parked);
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn('live_key');
            });
        }

        foreach (array_reverse($this->tables) as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'deleted_at')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropSoftDeletes();
            });
        }
    }

    /**
     * @param  list<string>  $columns
     */
    private function uniqueIndexName(string $tableName, array $columns): ?string
    {
        foreach (Schema::getIndexes($tableName) as $index) {
            if (($index['unique'] ?? false) !== true || ($index['primary'] ?? false) === true) {
                continue;
            }

            if ($index['columns'] === array_values($columns)) {
                return $index['name'];
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $columns
     */
    private function replaceUnique(string $tableName, string $indexName, array $columns): void
    {
        if (! Schema::hasIndex($tableName, $indexName)) {
            Schema::table($tableName, function (Blueprint $table) use ($indexName, $columns): void {
                $table->unique([...$columns, 'live_key'], $indexName);
            });

            return;
        }

        $parked = $this->foreignKeysBlockingIndex($tableName, $indexName);
        $this->dropForeignKeys($tableName, $parked);

        Schema::table($tableName, function (Blueprint $table) use ($indexName, $columns): void {
            $table->dropUnique($indexName);
            $table->unique([...$columns, 'live_key'], $indexName);
        });

        $this->restoreForeignKeys($tableName, $parked);
    }

    /**
     * MySQL refuses to drop an index that is the only one supporting a foreign key (error 1553).
     *
     * @return list<array{name: string|null, columns: list<string>, foreign_table: string, foreign_columns: list<string>, on_update: string|null, on_delete: string|null}>
     */
    private function foreignKeysBlockingIndex(string $tableName, string $indexName): array
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return [];
        }

        $indexes = Schema::getIndexes($tableName);
        $required = [];

        foreach (Schema::getForeignKeys($tableName) as $foreign) {
            $supporters = [];

            foreach ($indexes as $index) {
                $prefix = array_slice($index['columns'], 0, count($foreign['columns']));

                if ($prefix === array_values($foreign['columns'])) {
                    $supporters[] = $index['name'];
                }
            }

            if ($supporters === [$indexName]) {
                $required[] = $foreign;
            }
        }

        return $required;
    }

    /**
     * @param  list<array{name: string|null, columns: list<string>, foreign_table: string, foreign_columns: list<string>, on_update: string|null, on_delete: string|null}>  $foreignKeys
     */
    private function dropForeignKeys(string $tableName, array $foreignKeys): void
    {
        foreach ($foreignKeys as $foreign) {
            Schema::table($tableName, function (Blueprint $table) use ($foreign): void {
                $table->dropForeign($foreign['name']);
            });
        }
    }

    /**
     * @param  list<array{name: string|null, columns: list<string>, foreign_table: string, foreign_columns: list<string>, on_update: string|null, on_delete: string|null}>  $foreignKeys
     */
    private function restoreForeignKeys(string $tableName, array $foreignKeys): void
    {
        foreach ($foreignKeys as $foreign) {
            Schema::table($tableName, function (Blueprint $table) use ($foreign): void {
                $column = $table->foreign($foreign['columns'], $foreign['name'])
                    ->references($foreign['foreign_columns'])
                    ->on($foreign['foreign_table']);

                if (filled($foreign['on_update'])) {
                    $column->onUpdate($foreign['on_update']);
                }

                if (filled($foreign['on_delete'])) {
                    $column->onDelete($foreign['on_delete']);
                }
            });
        }
    }
};
