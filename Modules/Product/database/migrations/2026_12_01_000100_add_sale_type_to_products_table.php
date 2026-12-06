<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Items that are made in the kitchen but never sold (semi-finished like batter, finished like sambar).
 * is_for_sale = 0 keeps them out of POS, kiosk, table QR, WhatsApp, aggregators and checkout.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->boolean('is_for_sale')->default(true)->after('is_active');
            $table->string('internal_kind', 20)->nullable()->after('is_for_sale'); // semi_finished | finished
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['is_for_sale', 'internal_kind']);
        });
    }
};
