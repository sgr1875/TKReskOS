<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('hr_geofences', function (Blueprint $t) {
            $t->unsignedBigInteger('branch_id')->nullable()->after('company_id');
            $t->string('scope_type', 10)->default('global')->after('branch_id'); // global, branch
            $t->unsignedSmallInteger('priority')->default(100)->after('scope_type'); // lower number is checked first
            $t->json('active_days')->nullable()->after('priority'); // ISO weekdays 1-7; null means every day
            $t->string('on_violation', 10)->default('reject')->after('active_days'); // reject, flag
            $t->unsignedInteger('grace_distance_m')->default(5)->after('on_violation');
            $t->unsignedInteger('min_accuracy_m')->default(30)->after('grace_distance_m');
            $t->boolean('block_mock_location')->default(false)->after('min_accuracy_m');
        });

        Schema::table('hr_attendance_events', function (Blueprint $t) {
            $t->boolean('flagged')->default(false)->after('distance_m');
            $t->unsignedInteger('accuracy_m')->nullable()->after('flagged');
        });
    }

    public function down(): void
    {
        Schema::table('hr_attendance_events', function (Blueprint $t) {
            $t->dropColumn(['flagged', 'accuracy_m']);
        });
        Schema::table('hr_geofences', function (Blueprint $t) {
            $t->dropColumn(['branch_id', 'scope_type', 'priority', 'active_days', 'on_violation', 'grace_distance_m', 'min_accuracy_m', 'block_mock_location']);
        });
    }
};
