<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_designations', function (Blueprint $t) {
            if (! Schema::hasColumn('hr_designations', 'description')) {
                $t->string('description', 500)->nullable()->after('name');
            }
            if (! Schema::hasColumn('hr_designations', 'salary_grade')) {
                $t->string('salary_grade', 40)->nullable()->after('description');
            }
            if (! Schema::hasColumn('hr_designations', 'is_active')) {
                $t->boolean('is_active')->default(true)->after('salary_grade');
            }
        });

        Schema::table('hr_shift_templates', function (Blueprint $t) {
            if (! Schema::hasColumn('hr_shift_templates', 'branch_id')) {
                $t->unsignedBigInteger('branch_id')->nullable()->after('company_id');
            }
            if (! Schema::hasColumn('hr_shift_templates', 'description')) {
                $t->string('description', 500)->nullable()->after('name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hr_designations', fn (Blueprint $t) => $t->dropColumn(['description', 'salary_grade', 'is_active']));
        Schema::table('hr_shift_templates', fn (Blueprint $t) => $t->dropColumn(['branch_id', 'description']));
    }
};
