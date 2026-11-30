<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Menu card colours per branch: only the values that differ from the defaults are stored.
        Schema::create('wa_menu_themes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->unique();
            $table->json('colours');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_menu_themes');
    }
};
