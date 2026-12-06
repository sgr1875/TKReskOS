<?php

namespace Modules\Order\Listeners;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Enums\OrderType;
use Modules\Order\Events\OrderUpdateStatus;
use Modules\Order\Services\OrderStatus\OrderStatusLinkService;
use Modules\Sms\Services\WhatsApp\WhatsAppService;
use Throwable;

/**
 * Sends the takeaway "ready for pickup" WhatsApp alert once, when the order reaches Ready.
 * Uses the branch's own WhatsApp instance. Failures are logged and never block the kitchen.
 */
class SendTakeawayReadyWhatsApp
{
    public function handle(OrderUpdateStatus $event): void
    {
        if ($event->status !== OrderStatus::Ready) {
            return;
        }

        $order = DB::table('orders')->where('id', $event->order->id)
            ->first(['id', 'branch_id', 'reference_no', 'notify_whatsapp', 'notify_whatsapp_sent_at']);

        if (! $order || $order->notify_whatsapp === null || $order->notify_whatsapp_sent_at !== null) {
            return;
        }

        $whatsapp = app(WhatsAppService::class)->forBranch((int) $order->branch_id);
        if (! $whatsapp->enabled()) {
            return;
        }

        try {
            $whatsapp->sendOrderReady(
                \Modules\Order\Listeners\SendWebsiteOrderCompletedWhatsApp::whatsappNumber((string) $order->notify_whatsapp),
                (string) $order->reference_no,
                app(OrderStatusLinkService::class)->url((int) $order->id),
            );

            DB::table('orders')->where('id', $order->id)->update(['notify_whatsapp_sent_at' => now()]);
        } catch (Throwable $e) {
            Log::warning('Takeaway WhatsApp ready message failed.', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }
}
