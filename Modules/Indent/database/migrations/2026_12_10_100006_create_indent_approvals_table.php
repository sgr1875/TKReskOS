<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Append-only decision history. Lines holds the per-item approved quantities decided at this step.
     */
    public function up(): void
    {
        Schema::create('indent_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('indent_id')->constrained('indents')->cascadeOnDelete();
            $table->unsignedTinyInteger('level');
            $table->string('action', 16);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->text('remarks')->nullable();
            $table->json('lines')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('indent_approvals');
    }
};
