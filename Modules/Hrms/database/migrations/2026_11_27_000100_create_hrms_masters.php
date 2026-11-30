<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_departments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->string('name', 120);
            $t->timestamps();
            $t->unique(['company_id', 'name']);
        });

        Schema::create('hr_designations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->string('name', 120);
            $t->timestamps();
            $t->unique(['company_id', 'name']);
        });

        Schema::create('hr_document_types', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->string('name', 120);
            $t->boolean('is_required')->default(false);
            $t->timestamps();
            $t->unique(['company_id', 'name']);
        });

        Schema::create('hr_holidays', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1)->index();
            $t->date('holiday_date');
            $t->string('name', 120);
            $t->timestamps();
            $t->unique(['company_id', 'holiday_date']);
        });
    }

    public function down(): void
    {
        foreach (['hr_holidays', 'hr_document_types', 'hr_designations', 'hr_departments'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
