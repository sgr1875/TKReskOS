<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product packing charge (per unit, applied to takeaway orders) and serving windows.
 * A product with no serving windows is served all day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'packing_charge')) {
                $table->decimal('packing_charge', 10, 2)->default(0)->after('takeaway_available');
            }
        });

        if (! Schema::hasTable('product_serving_windows')) {
            Schema::create('product_serving_windows', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->time('start_time');
                // NULL end_time means "until closing" (end of day).
                $table->time('end_time')->nullable();
                $table->unsignedSmallInteger('sort')->default(0);
                $table->timestamps();

                $table->index('product_id');
                $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_serving_windows');
        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'packing_charge')) {
                $table->dropColumn('packing_charge');
            }
        });
    }
};
