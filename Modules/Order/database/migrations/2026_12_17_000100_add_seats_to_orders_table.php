<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Chairs (1..capacity) an order covers on a shared table, e.g. "2,3". Each order is billed separately. */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('seats', 100)->nullable()->after('is_vip');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('seats');
        });
    }
};
