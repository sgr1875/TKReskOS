<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            // Paused deliveries are kept out of driver offers until resumed.
            $table->timestamp('paused_at')->nullable();
            $table->unsignedSmallInteger('retry_count')->default(0);
        });

        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            $table->branch(false);
            $table->string('name', 80);
            $table->string('type', 10); // radius | polygon
            $table->decimal('center_lat', 10, 7)->nullable();
            $table->decimal('center_lng', 10, 7)->nullable();
            $table->decimal('radius_km', 6, 2)->nullable();
            $table->json('polygon')->nullable(); // [[lat, lng], ...]
            $table->decimal('fee', 10, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['branch_id', 'is_active']);
        });

        Schema::create('delivery_peak_surcharges', function (Blueprint $table) {
            $table->id();
            $table->branch(false);
            $table->string('name', 80);
            $table->json('weekdays'); // 0 = Sunday ... 6 = Saturday
            $table->string('start_time', 5); // HH:MM
            $table->string('end_time', 5); // HH:MM, may be earlier than start for overnight windows
            $table->string('type', 10); // fixed | percent
            $table->decimal('amount', 10, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('delivery_payout_batches', function (Blueprint $table) {
            $table->id();
            $table->branch(false);
            $table->foreignId('rider_id')->constrained('delivery_riders')->cascadeOnDelete();
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->decimal('total', 10, 2)->default(0);
            $table->string('reference', 80)->nullable();
            $table->string('paid_by', 60)->nullable();
            $table->timestamp('paid_at');
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::table('delivery_driver_earnings', function (Blueprint $table) {
            $table->foreignId('payout_batch_id')->nullable()->constrained('delivery_payout_batches')->nullOnDelete();
        });

        Schema::create('delivery_payout_issues', function (Blueprint $table) {
            $table->id();
            $table->branch(false);
            $table->foreignId('rider_id')->constrained('delivery_riders')->cascadeOnDelete();
            $table->foreignId('earning_id')->nullable()->constrained('delivery_driver_earnings')->nullOnDelete();
            $table->string('message', 500);
            $table->string('status', 10)->default('open')->index(); // open | resolved
            $table->string('resolution', 255)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->string('raised_by', 60)->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_payout_issues');
        Schema::table('delivery_driver_earnings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payout_batch_id');
        });
        Schema::dropIfExists('delivery_payout_batches');
        Schema::dropIfExists('delivery_peak_surcharges');
        Schema::dropIfExists('delivery_zones');
        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropColumn(['paused_at', 'retry_count']);
        });
    }
};
