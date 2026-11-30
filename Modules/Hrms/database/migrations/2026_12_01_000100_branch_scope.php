<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Idempotent: MySQL DDL is not transactional, so a run that stopped midway must be safe to repeat.
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('hr_employees', 'branch_id')) {
            Schema::table('hr_employees', function (Blueprint $t) {
                $t->unsignedBigInteger('branch_id')->nullable()->index()->after('company_id');
            });
        }
        if (! Schema::hasColumn('hr_departments', 'branch_id')) {
            Schema::table('hr_departments', function (Blueprint $t) {
                $t->unsignedBigInteger('branch_id')->nullable()->index()->after('company_id'); // null = every branch
            });
        }
        if (! Schema::hasColumn('hr_designations', 'branch_id')) {
            Schema::table('hr_designations', function (Blueprint $t) {
                $t->unsignedBigInteger('branch_id')->nullable()->index()->after('company_id');
            });
        }
        if (! Schema::hasColumn('hr_designations', 'department_id')) {
            Schema::table('hr_designations', function (Blueprint $t) {
                $t->unsignedBigInteger('department_id')->nullable()->index()->after('branch_id'); // null = any department
            });
        }
        if (! Schema::hasTable('hr_user_branch_access')) {
            Schema::create('hr_user_branch_access', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->unsignedBigInteger('branch_id');
                $t->timestamps();
                $t->unique(['user_id', 'branch_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_user_branch_access');
        Schema::table('hr_designations', fn (Blueprint $t) => $t->dropColumn(['branch_id', 'department_id']));
        Schema::table('hr_departments', fn (Blueprint $t) => $t->dropColumn('branch_id'));
        Schema::table('hr_employees', fn (Blueprint $t) => $t->dropColumn('branch_id'));
    }
};
