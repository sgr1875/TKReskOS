<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Outbound messages to Swiggy / Zomato (order status, menu). Written here first, then sent by the channel,
 * so a failed send is kept and can be retried.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aggregator_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20);
            $table->string('kind', 30);
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->json('payload');
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aggregator_outbox');
    }
};
