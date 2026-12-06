<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cuisines (North Indian, South Indian, Continental...). A product can have one or more.
        Schema::create('cuisines', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('slug', 60)->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_cuisine', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('cuisine_id')->constrained('cuisines')->cascadeOnDelete();
            $table->primary(['product_id', 'cuisine_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_cuisine');
        Schema::dropIfExists('cuisines');
    }
};
