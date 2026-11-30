<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->unsignedBigInteger('user_id')->nullable()->index();
            $t->unsignedBigInteger('branch_id')->nullable()->index();
            $t->string('employee_code', 30);
            $t->string('name', 120);
            $t->string('phone', 30)->nullable();
            $t->string('email', 120)->nullable();
            $t->string('department', 60)->nullable();
            $t->string('position', 60)->nullable();
            $t->date('joined_on');
            $t->string('status', 20)->default('active'); // active, on_leave, resigned
            $t->timestamps();
            $t->unique(['company_id', 'employee_code']);
        });

        Schema::create('hr_shift_templates', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->string('name', 60);
            $t->time('start_time');
            $t->time('end_time');
            $t->unsignedSmallInteger('break_minutes')->default(0);
            $t->boolean('crosses_midnight')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('hr_shift_assignments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $t->foreignId('shift_template_id')->constrained('hr_shift_templates')->restrictOnDelete();
            $t->date('work_date');
            $t->timestamps();
            $t->unique(['employee_id', 'work_date']);
        });

        Schema::create('hr_attendance', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $t->date('work_date');
            $t->dateTime('clock_in_at')->nullable();
            $t->dateTime('clock_out_at')->nullable();
            $t->unsignedInteger('worked_minutes')->default(0);
            $t->unsignedInteger('overtime_minutes')->default(0);
            $t->string('source', 20)->default('manual'); // manual, clock
            $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->unique(['employee_id', 'work_date']);
        });

        Schema::create('hr_leave_types', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->string('name', 60);
            $t->boolean('is_paid')->default(true);
            $t->decimal('annual_quota_days', 6, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('hr_leave_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $t->foreignId('leave_type_id')->constrained('hr_leave_types')->restrictOnDelete();
            $t->date('start_date');
            $t->date('end_date');
            $t->decimal('days', 6, 2);
            $t->string('reason', 255)->nullable();
            $t->string('status', 20)->default('pending'); // pending, approved, rejected, cancelled
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->dateTime('decided_at')->nullable();
            $t->timestamps();
        });

        // Effective-dated: the row with the latest effective_from <= date is in force.
        Schema::create('hr_salary_structures', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $t->date('effective_from');
            $t->decimal('monthly_salary', 12, 2);
            $t->decimal('overtime_hourly_rate', 10, 2)->default(0);
            $t->timestamps();
            $t->unique(['employee_id', 'effective_from']);
        });

        Schema::create('hr_advances', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $t->decimal('amount', 12, 2);
            $t->decimal('monthly_deduction', 12, 2);
            $t->decimal('balance', 12, 2);
            $t->date('given_on');
            $t->string('status', 20)->default('open'); // open, settled
            $t->timestamps();
        });

        Schema::create('hr_payroll_runs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->date('period_month'); // first day of the month
            $t->string('status', 20)->default('draft'); // draft, finalized
            $t->decimal('total_net', 14, 2)->default(0);
            $t->unsignedBigInteger('finalized_by')->nullable();
            $t->dateTime('finalized_at')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'period_month']);
        });

        Schema::create('hr_payslips', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->foreignId('payroll_run_id')->constrained('hr_payroll_runs')->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $t->unsignedSmallInteger('rostered_days');
            $t->unsignedSmallInteger('present_days');
            $t->unsignedSmallInteger('paid_leave_days');
            $t->unsignedSmallInteger('absent_days');
            $t->decimal('monthly_salary', 12, 2);
            $t->decimal('base_pay', 12, 2);
            $t->unsignedInteger('overtime_minutes');
            $t->decimal('overtime_pay', 12, 2);
            $t->decimal('advance_deduction', 12, 2);
            $t->decimal('gross', 12, 2);
            $t->decimal('net', 12, 2);
            $t->timestamps();
            $t->unique(['payroll_run_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        foreach (['hr_payslips', 'hr_payroll_runs', 'hr_advances', 'hr_salary_structures', 'hr_leave_requests', 'hr_leave_types', 'hr_attendance', 'hr_shift_assignments', 'hr_shift_templates', 'hr_employees'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
