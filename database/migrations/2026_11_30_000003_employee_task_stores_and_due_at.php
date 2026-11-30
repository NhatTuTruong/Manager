<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_task_store', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['employee_task_id', 'store_id']);
            $table->index('store_id');
        });

        // Copy dữ liệu store_id cũ sang bảng nối để không mất liên kết.
        $tasks = DB::table('employee_tasks')->whereNotNull('store_id')->select('id', 'store_id')->get();

        foreach ($tasks as $task) {
            DB::table('employee_task_store')->updateOrInsert(
                ['employee_task_id' => $task->id, 'store_id' => $task->store_id],
                ['created_at' => now(), 'updated_at' => now()],
            );
        }

        // Hạn hoàn thành cần cả giờ: thêm cột datetime mới (giữ cột cũ để tương thích).
        if (! Schema::hasColumn('employee_tasks', 'due_at')) {
            Schema::table('employee_tasks', function (Blueprint $table): void {
                $table->dateTime('due_at')->nullable()->after('due_date');
            });

            DB::table('employee_tasks')->whereNotNull('due_date')->update([
                'due_at' => DB::raw('due_date'),
            ]);

            Schema::table('employee_tasks', function (Blueprint $table): void {
                $table->index('due_at');
            });
        }
    }

    public function down(): void
    {
        Schema::table('employee_tasks', function (Blueprint $table): void {
            $table->dropIndex(['due_at']);
            $table->dropColumn('due_at');
        });

        Schema::dropIfExists('employee_task_store');
    }
};
