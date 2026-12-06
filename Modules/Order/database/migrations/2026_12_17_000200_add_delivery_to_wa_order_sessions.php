<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Delivery choice made in the WhatsApp chat: null while the customer is ordering takeaway.
        Schema::table('wa_order_sessions', function (Blueprint $table) {
            $table->string('fulfilment', 10)->nullable()->after('cart');
            $table->text('address')->nullable()->after('fulfilment');
            $table->string('landmark', 120)->nullable()->after('address');
            $table->decimal('lat', 10, 7)->nullable()->after('landmark');
            $table->decimal('lng', 10, 7)->nullable()->after('lat');
        });
    }

    public function down(): void
    {
        Schema::table('wa_order_sessions', function (Blueprint $table) {
            $table->dropColumn(['fulfilment', 'address', 'landmark', 'lat', 'lng']);
        });
    }
};
