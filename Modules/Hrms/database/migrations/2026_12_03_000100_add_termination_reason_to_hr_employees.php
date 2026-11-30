<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_employees', function (Blueprint $t) {
            if (! Schema::hasColumn('hr_employees', 'termination_reason')) {
                $t->text('termination_reason')->nullable()->after('termination_date');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hr_employees', function (Blueprint $t) {
            if (Schema::hasColumn('hr_employees', 'termination_reason')) {
                $t->dropColumn('termination_reason');
            }
        });
    }
};
