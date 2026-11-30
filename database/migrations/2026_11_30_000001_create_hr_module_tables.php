<?php

use App\Enums\EmployeeTaskStatus;
use App\Enums\EmploymentStatus;
use App\Enums\WorkShift;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('phone', 32)->nullable()->after('email');
            $table->date('started_at')->nullable()->after('phone');
            $table->string('employment_status', 16)->default(EmploymentStatus::Working->value)->after('started_at');
        });

        Schema::create('work_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assignee_user_id')->constrained('users')->cascadeOnDelete();
            $table->date('work_date');
            $table->string('shift', 16)->default(WorkShift::FullDay->value);
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'assignee_user_id', 'work_date']);
        });

        Schema::create('store_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assignee_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->date('assigned_at')->nullable();
            $table->date('handed_over_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['assignee_user_id', 'store_id']);
            $table->index(['store_id', 'is_active']);
        });

        Schema::create('employee_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assignee_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 16)->default(EmployeeTaskStatus::Todo->value);
            $table->date('due_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index('due_date');
        });

        Schema::create('employee_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assignee_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('period_month', 7);
            $table->unsignedInteger('stores_assigned')->default(0);
            $table->unsignedInteger('stores_checked')->default(0);
            $table->unsignedInteger('commissions_updated')->default(0);
            $table->unsignedInteger('commissions_missing')->default(0);
            $table->unsignedInteger('issues_found')->default(0);
            $table->unsignedInteger('issues_resolved')->default(0);
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'assignee_user_id', 'period_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_reports');
        Schema::dropIfExists('employee_tasks');
        Schema::dropIfExists('store_assignments');
        Schema::dropIfExists('work_schedules');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['phone', 'started_at', 'employment_status']);
        });
    }
};
