<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_riders', function (Blueprint $table) {
            // Drivers added by staff are approved straight away; self sign-ups start at documents_pending.
            $table->string('onboarding_status', 20)->default('approved')->index();
            $table->timestamp('phone_verified_at')->nullable();
            $table->text('aadhaar_number')->nullable();
            $table->text('pan_number')->nullable();
            $table->text('license_number')->nullable();
            $table->string('aadhaar_image_path')->nullable();
            $table->string('pan_image_path')->nullable();
            $table->string('license_image_path')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('delivery_riders', function (Blueprint $table) {
            $table->dropIndex(['onboarding_status']);
            $table->dropColumn([
                'onboarding_status', 'phone_verified_at', 'aadhaar_number', 'pan_number', 'license_number',
                'aadhaar_image_path', 'pan_image_path', 'license_image_path', 'submitted_at', 'reviewed_at',
                'rejection_reason',
            ]);
        });
    }
};
