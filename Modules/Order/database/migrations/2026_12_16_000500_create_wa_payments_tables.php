<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One payment record per WhatsApp order. Status: awaiting -> reference_received -> paid.
        Schema::create('wa_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->unique();
            $table->unsignedBigInteger('branch_id');
            $table->string('phone', 20);
            $table->decimal('amount', 12, 2);
            $table->string('status', 24)->default('awaiting');
            $table->string('reference', 40)->nullable();
            $table->timestamp('reference_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'phone', 'status']);
        });

        // Per-branch switch: when on, confirming a payment also sends the order to the kitchen.
        Schema::create('wa_payment_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->unique();
            $table->boolean('release_on_payment')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_payment_settings');
        Schema::dropIfExists('wa_payments');
    }
};
