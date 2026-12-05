<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_riders', function (Blueprint $table) {
            $table->string('gender', 10)->nullable()->after('name');
        });

        Schema::table('delivery_otps', function (Blueprint $table) {
            $table->string('gender', 10)->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_riders', fn (Blueprint $table) => $table->dropColumn('gender'));
        Schema::table('delivery_otps', fn (Blueprint $table) => $table->dropColumn('gender'));
    }
};
