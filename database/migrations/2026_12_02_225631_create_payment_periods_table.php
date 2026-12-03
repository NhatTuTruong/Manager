<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->date('period_month');
            $table->decimal('amount', 12, 2);
            $table->decimal('amount_usd', 12, 2);
            $table->timestamps();

            $table->unique(['payment_id', 'period_month']);
            $table->index('period_month');
        });

        $driver = Schema::getConnection()->getDriverName();
        $monthSql = $driver === 'sqlite'
            ? "date(paid_on, 'start of month')"
            : 'DATE_FORMAT(paid_on, "%Y-%m-01")';

        DB::statement("
            INSERT INTO payment_periods (payment_id, period_month, amount, amount_usd, created_at, updated_at)
            SELECT id, {$monthSql}, amount, amount_usd, created_at, updated_at
            FROM payments
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_periods');
    }
};
