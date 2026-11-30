<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('hr_overtime_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $t->date('work_date');
            $t->unsignedInteger('minutes');
            $t->string('reason', 255)->nullable();
            $t->string('status', 20)->default('pending'); // pending, approved, rejected
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->dateTime('decided_at')->nullable();
            $t->timestamps();
        });

        Schema::create('hr_attendance_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $t->string('event_type', 10); // in, out
            $t->dateTime('occurred_at');
            $t->string('source', 20); // clock, manual
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->unsignedInteger('distance_m')->nullable(); // distance to the matched geofence
            $t->timestamps();
            $t->index(['employee_id', 'occurred_at']);
        });

        Schema::create('hr_attendance_policies', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->unique();
            $t->unsignedSmallInteger('grace_minutes')->default(0); // late clock-in tolerated without being counted late
            $t->timestamps();
        });

        Schema::create('hr_geofences', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->string('name', 80);
            $t->decimal('latitude', 10, 7);
            $t->decimal('longitude', 10, 7);
            $t->unsignedInteger('radius_m')->default(100);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('hr_audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action', 60);
            $t->string('subject', 60);
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('summary', 255);
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_audit_logs');
        Schema::dropIfExists('hr_geofences');
        Schema::dropIfExists('hr_attendance_policies');
        Schema::dropIfExists('hr_attendance_events');
        Schema::dropIfExists('hr_overtime_requests');
    }
};
