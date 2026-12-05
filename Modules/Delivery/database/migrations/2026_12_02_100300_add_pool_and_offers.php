<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_riders', function (Blueprint $table) {
            $table->boolean('is_online')->default(false)->index();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamp('location_at')->nullable();
            $table->string('fcm_token', 255)->nullable();
        });

        Schema::table('deliveries', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedTinyInteger('dispatch_round')->default(0);
            $table->timestamp('dispatched_at')->nullable();
        });

        Schema::create('delivery_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rider_id')->constrained('delivery_riders')->cascadeOnDelete();
            $table->unsignedTinyInteger('round')->default(1);
            $table->string('status', 15)->default('sent')->index(); // sent, accepted, rejected, expired, lost
            $table->timestamp('sent_at')->useCurrent();
            $table->timestamp('responded_at')->nullable();
            $table->unique(['delivery_id', 'rider_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_offers');
        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'dispatch_round', 'dispatched_at']);
        });
        Schema::table('delivery_riders', function (Blueprint $table) {
            $table->dropColumn(['is_online', 'latitude', 'longitude', 'location_at', 'fcm_token']);
        });
    }
};
