<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            // Evolution API instance (one WhatsApp number) for this branch. Empty = the shared instance from Services.
            $table->string('whatsapp_instance_name', 100)->nullable()->after('currency');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('whatsapp_instance_name');
        });
    }
};
