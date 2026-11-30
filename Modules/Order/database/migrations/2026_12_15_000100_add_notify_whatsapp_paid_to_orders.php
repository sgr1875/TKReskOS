<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // When the payment-received WhatsApp message was sent. Kept apart from the ready alert timestamp.
            $table->timestamp('notify_whatsapp_paid_sent_at')->nullable()->after('notify_whatsapp_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('notify_whatsapp_paid_sent_at');
        });
    }
};
