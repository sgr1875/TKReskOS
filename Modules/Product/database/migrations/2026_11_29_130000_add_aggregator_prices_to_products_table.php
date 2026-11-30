<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional Swiggy and Zomato menu prices. Null means "use the product price".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->decimal('swiggy_price', 18, 4)->unsigned()->nullable()->after('packing_charge');
            $table->decimal('zomato_price', 18, 4)->unsigned()->nullable()->after('swiggy_price');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['swiggy_price', 'zomato_price']);
        });
    }
};
