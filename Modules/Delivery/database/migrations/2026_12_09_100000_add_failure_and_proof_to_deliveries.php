<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->string('failure_reason', 255)->nullable();
            // Path on the private disk (storage/app/private). Never served without the admin or the assigned rider.
            $table->string('proof_path', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropColumn(['failure_reason', 'proof_path']);
        });
    }
};
