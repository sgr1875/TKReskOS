<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_riders', function (Blueprint $table) {
            $table->id();
            $table->branch(false);
            $table->string('name');
            $table->string('phone', 20);
            $table->string('pin_hash');
            $table->string('api_token_hash', 64)->nullable()->index();
            $table->timestamp('api_token_expires_at')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->unique(['branch_id', 'phone']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_riders');
    }
};
