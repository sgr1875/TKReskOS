<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_settings', function (Blueprint $table) {
            $table->id();
            $table->branch(false);
            $table->string('fee_mode', 10)->default('km');
            $table->decimal('base_km', 6, 2)->default(2);
            $table->decimal('base_fee', 10, 2)->default(20);
            $table->decimal('per_km_fee', 10, 2)->default(8);
            $table->decimal('max_km', 6, 2)->default(10);
            $table->decimal('min_order', 10, 2)->default(0);
            $table->boolean('cod_enabled')->default(false);
            $table->json('areas')->nullable();
            $table->timestamps();
            $table->unique('branch_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_settings');
    }
};
