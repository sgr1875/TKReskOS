<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only customised templates are stored. A missing row means the built-in default is used.
        Schema::create('delivery_message_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_message_templates');
    }
};
