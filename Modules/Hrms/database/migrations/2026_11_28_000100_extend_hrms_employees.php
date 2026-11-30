<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_employees', function (Blueprint $t) {
            $t->unsignedBigInteger('department_id')->nullable()->after('department');
            $t->unsignedBigInteger('designation_id')->nullable()->after('position');
            $t->unsignedBigInteger('manager_id')->nullable();
            $t->date('date_of_birth')->nullable();
            $t->string('gender', 10)->nullable();
            $t->string('marital_status', 20)->nullable();
            $t->string('emergency_contact', 30)->nullable();
            $t->date('termination_date')->nullable();
            $t->text('present_address')->nullable();
            $t->text('permanent_address')->nullable();
            $t->text('notes')->nullable();
            // Sensitive: written and returned only with the hrms_payroll permission.
            $t->string('id_number', 60)->nullable();
            $t->string('bank_name', 120)->nullable();
            $t->string('bank_branch', 120)->nullable();
            $t->string('bank_account_name', 120)->nullable();
            $t->string('bank_iban', 34)->nullable();
            $t->string('bank_swift', 11)->nullable();
        });

        // Effective-dated shift rows as entered on the employee form. The roster (hr_shift_assignments)
        // is generated from these rows, so the two never disagree.
        Schema::create('hr_employee_shifts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $t->foreignId('shift_template_id')->constrained('hr_shift_templates')->restrictOnDelete();
            $t->date('effective_from');
            $t->date('effective_to')->nullable();
            $t->json('working_days'); // ISO weekdays: 1 = Monday ... 7 = Sunday
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employee_shifts');
        Schema::table('hr_employees', function (Blueprint $t) {
            $t->dropColumn([
                'department_id', 'designation_id', 'manager_id', 'date_of_birth', 'gender', 'marital_status',
                'emergency_contact', 'termination_date', 'present_address', 'permanent_address', 'notes',
                'id_number', 'bank_name', 'bank_branch', 'bank_account_name', 'bank_iban', 'bank_swift',
            ]);
        });
    }
};
