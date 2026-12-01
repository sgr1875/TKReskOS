<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Marks a bill line that was added by the kiosk surprise wheel (priced at ₹0).
     */
    public function up(): void
    {
        Schema::table('order_products', function (Blueprint $table) {
            $table->string('spin_reward', 40)->nullable()->after('loyalty_gift_id');
        });
    }

    public function down(): void
    {
        Schema::table('order_products', function (Blueprint $table) {
            $table->dropColumn('spin_reward');
        });
    }
};
