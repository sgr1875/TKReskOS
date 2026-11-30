<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Amount an aggregator actually paid into the bank for one business day, entered by staff from the platform
 * settlement report. Never inferred: a day with no row means "not received yet".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aggregator_settlements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->index();
            $table->date('business_date');
            $table->string('platform', 20);
            $table->decimal('received_amount', 18, 4)->unsigned();
            $table->string('reference', 120)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'business_date', 'platform']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aggregator_settlements');
    }
};
