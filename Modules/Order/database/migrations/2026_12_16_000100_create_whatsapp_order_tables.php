<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One conversation per customer phone per branch: the step and the items chosen so far.
        Schema::create('wa_order_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id');
            $table->string('phone', 20);
            $table->json('cart')->nullable();
            $table->timestamps();
            $table->unique(['branch_id', 'phone']);
        });

        // Inbound message ids already handled, so a redelivered webhook does not place a second order.
        Schema::create('wa_inbound_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id');
            $table->string('message_id', 120)->unique();
            $table->string('phone', 20);
            $table->string('body', 500)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_inbound_messages');
        Schema::dropIfExists('wa_order_sessions');
    }
};
