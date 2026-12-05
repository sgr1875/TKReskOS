<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_incentive_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->unique();
            $table->unsignedSmallInteger('daily_target')->default(0);
            $table->decimal('daily_bonus', 10, 2)->default(0);
            $table->unsignedSmallInteger('weekly_target')->default(0);
            $table->decimal('weekly_bonus', 10, 2)->default(0);
            $table->unsignedSmallInteger('monthly_target')->default(0);
            $table->decimal('monthly_bonus', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::table('delivery_riders', function (Blueprint $table) {
            $table->string('tier', 10)->default('silver')->index();
            $table->boolean('tier_manual')->default(false);
            $table->timestamp('tier_changed_at')->nullable();
            // Replaced by the branch-wide rules above.
            $table->dropColumn(['weekly_target_orders', 'weekly_bonus']);
        });
    }

    public function down(): void
    {
        Schema::table('delivery_riders', function (Blueprint $table) {
            $table->unsignedSmallInteger('weekly_target_orders')->default(0);
            $table->decimal('weekly_bonus', 10, 2)->default(0);
            $table->dropIndex(['tier']);
            $table->dropColumn(['tier', 'tier_manual', 'tier_changed_at']);
        });
        Schema::dropIfExists('delivery_incentive_settings');
    }
};
