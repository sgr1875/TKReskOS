<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('indent_items', function (Blueprint $table) {
            // reserved: held for this indent at approval. issued: sent by the store.
            // received: confirmed by the department. returned: sent back unused. short: could not be reserved or issued.
            foreach (['reserved_qty', 'issued_qty', 'received_qty', 'returned_qty', 'short_qty'] as $column) {
                $table->decimal($column, 14, 3)->default(0);
            }
        });
    }

    public function down(): void
    {
        Schema::table('indent_items', function (Blueprint $table) {
            $table->dropColumn(['reserved_qty', 'issued_qty', 'received_qty', 'returned_qty', 'short_qty']);
        });
    }
};
