<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('indents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->default(1)->index();
            $table->createdBy();
            $table->branch(false);
            $table->string('number', 32);
            $table->foreignId('department_id')->constrained('indent_departments')->restrictOnDelete();
            $table->foreignId('cost_centre_id')->nullable()->constrained('indent_cost_centres')->nullOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('issue_store_id')->nullable()->constrained('stock_locations')->nullOnDelete();
            $table->string('status', 24);
            $table->string('priority', 16);
            $table->date('indent_date');
            $table->dateTime('required_at');
            $table->string('purpose');
            $table->text('remarks')->nullable();
            $table->unsignedTinyInteger('current_level')->default(1);
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'number']);
            $table->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('indents');
    }
};
