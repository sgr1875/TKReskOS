<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Per-branch overrides for the WhatsApp bot's messages. A missing row uses the built-in default.
        Schema::create('wa_order_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id');
            $table->string('key', 40);
            $table->text('body');
            $table->timestamps();
            $table->unique(['branch_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_order_templates');
    }
};
