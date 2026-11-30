<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Swiggy / Zomato aggregator intake: every inbound event is stored once (idempotent by platform + event id),
 * and each platform item is mapped to a TKRestOS product.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aggregator_events', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20);
            $table->string('event_id', 120);
            $table->string('type', 60);
            $table->string('platform_order_id', 120)->nullable()->index();
            $table->string('status', 20)->default('received')->index();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->text('error')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->unique(['platform', 'event_id']);
        });

        Schema::create('aggregator_item_maps', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20);
            $table->string('external_item_id', 120);
            $table->unsignedBigInteger('product_id')->index();
            $table->timestamps();

            $table->unique(['platform', 'external_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aggregator_item_maps');
        Schema::dropIfExists('aggregator_events');
    }
};
