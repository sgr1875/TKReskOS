<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Optional WhatsApp number given at the kiosk for a takeaway ready alert. Digits with country code.
            $table->string('notify_whatsapp', 20)->nullable()->after('reference_no');
            $table->timestamp('notify_whatsapp_sent_at')->nullable()->after('notify_whatsapp');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['notify_whatsapp', 'notify_whatsapp_sent_at']);
        });
    }
};
