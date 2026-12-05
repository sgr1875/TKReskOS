<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_riders', function (Blueprint $table) {
            $table->unsignedSmallInteger('weekly_target_orders')->default(0);
            $table->decimal('weekly_bonus', 10, 2)->default(0);
            $table->timestamp('on_duty_since')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('delivery_riders', function (Blueprint $table) {
            $table->dropColumn(['weekly_target_orders', 'weekly_bonus', 'on_duty_since']);
        });
    }
};
