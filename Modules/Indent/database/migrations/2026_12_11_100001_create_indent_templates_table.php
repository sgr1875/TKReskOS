<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('indent_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->default(1)->index();
            $table->createdBy();
            $table->branch(false);
            $table->foreignId('department_id')->constrained('indent_departments')->restrictOnDelete();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['branch_id', 'department_id', 'name']);
        });

        Schema::create('indent_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('indent_templates')->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->decimal('default_qty', 14, 3);
            $table->string('remarks')->nullable();
            $table->timestamps();

            $table->unique(['template_id', 'ingredient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('indent_template_items');
        Schema::dropIfExists('indent_templates');
    }
};
