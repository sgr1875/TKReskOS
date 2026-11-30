<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-item channel availability for the kiosk: whether a product can be ordered for dine-in
 * and/or takeaway. Defaults to available so existing rows keep working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'dine_in_available')) {
                $table->boolean('dine_in_available')->default(true)->after('is_active');
            }
            if (! Schema::hasColumn('products', 'takeaway_available')) {
                $table->boolean('takeaway_available')->default(true)->after('dine_in_available');
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            foreach (['takeaway_available', 'dine_in_available'] as $column) {
                if (Schema::hasColumn('products', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
