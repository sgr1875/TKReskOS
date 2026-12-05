<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_settings', function (Blueprint $table) {
            // Flat amount a driver earns for each delivered order. 0 until the branch sets it.
            $table->decimal('driver_fee_per_delivery', 10, 2)->default(0);
        });

        Schema::create('delivery_driver_earnings', function (Blueprint $table) {
            $table->id();
            $table->branch(false);
            $table->foreignId('rider_id')->constrained('delivery_riders')->cascadeOnDelete();
            $table->foreignId('delivery_id')->unique()->constrained('deliveries')->cascadeOnDelete();
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('status', 10)->default('pending')->index(); // pending | voided
            $table->string('void_reason', 255)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'rider_id']);
        });

        Schema::create('delivery_cod_handovers', function (Blueprint $table) {
            $table->id();
            $table->branch(false);
            $table->foreignId('rider_id')->constrained('delivery_riders')->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('recorded_by', 60)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'rider_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_cod_handovers');
        Schema::dropIfExists('delivery_driver_earnings');
        Schema::table('delivery_settings', function (Blueprint $table) {
            $table->dropColumn('driver_fee_per_delivery');
        });
    }
};
