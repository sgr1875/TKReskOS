<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audited override for the kitchen fire gate (FIRE-001).
 * Records who released a pay-first order to the kitchen before payment, when, and why.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'kitchen_fire_override_at')) {
                $table->timestamp('kitchen_fire_override_at')->nullable();
            }
            if (! Schema::hasColumn('orders', 'kitchen_fire_override_by')) {
                $table->unsignedBigInteger('kitchen_fire_override_by')->nullable();
            }
            if (! Schema::hasColumn('orders', 'kitchen_fire_override_reason')) {
                $table->string('kitchen_fire_override_reason', 500)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            foreach (['kitchen_fire_override_reason', 'kitchen_fire_override_by', 'kitchen_fire_override_at'] as $column) {
                if (Schema::hasColumn('orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
