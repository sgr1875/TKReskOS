<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_otps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->index();
            $table->string('phone', 20)->index();
            $table->string('purpose', 20); // signup, pin_reset
            $table->string('code_hash');
            $table->string('name', 120)->nullable();   // signup only: the driver's name
            $table->string('pin_hash')->nullable();    // the PIN chosen at sign-up or reset
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_otps');
    }
};
