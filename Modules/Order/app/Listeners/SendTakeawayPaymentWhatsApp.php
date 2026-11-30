<?php

namespace Modules\Order\Listeners;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Order\Enums\OrderType;
use Modules\Order\Events\OrderPaid;
use Modules\Order\Models\Order;
use Modules\Order\Services\OrderStatus\OrderStatusLinkService;
use Modules\Printer\Enum\PrintContentType;
use Modules\Printer\Enum\PrinterPaperSize;
use Modules\Printer\Factories\PrintContents\PrintBillContentFactory;
use Modules\Printer\Services\Render\PrintRenderServiceInterface;
use Modules\Sms\Services\WhatsApp\WhatsAppService;
use Throwable;

/**
 * Sends the payment-received WhatsApp note once for a takeaway order that has a WhatsApp number.
 * Uses the branch's own WhatsApp instance. Failures are logged and never block payment.
 */
class SendTakeawayPaymentWhatsApp
{
    public function handle(OrderPaid $event): void
    {
        $order = DB::table('orders as o')
            ->join('branches as b', 'b.id', '=', 'o.branch_id')
            ->where('o.id', $event->order->id)
            ->first([
                'o.id', 'o.branch_id', 'o.type', 'o.reference_no', 'o.total',
                'o.notify_whatsapp', 'o.notify_whatsapp_paid_sent_at', 'b.currency',
            ]);

        if (
            ! $order
            || $order->type !== OrderType::Takeaway->value
            || $order->notify_whatsapp === null
            || $order->notify_whatsapp_paid_sent_at !== null
        ) {
            return;
        }

        $whatsapp = app(WhatsAppService::class)->forBranch((int) $order->branch_id);
        if (! $whatsapp->enabled()) {
            return;
        }

        $reference = (string) $order->reference_no;
        $amount = $order->currency.' '.number_format((float) $order->total, 2);
        $trackUrl = app(OrderStatusLinkService::class)->url((int) $order->id);
        $caption = WhatsAppService::paymentMessage($reference, $amount, withReceipt: true, trackUrl: $trackUrl);

        try {
            // The receipt is the same bill the kiosk prints. If it cannot be produced or sent, the text note still goes out.
            try {
                $whatsapp->sendDocument($order->notify_whatsapp, $this->receiptPdf($event->order->id), 'receipt-'.$reference.'.pdf', $caption);
            } catch (Throwable $e) {
                Log::warning('Takeaway receipt not sent; sending the text note instead.', ['order_id' => $order->id, 'error' => $e->getMessage()]);

                $whatsapp->sendPaymentReceived($order->notify_whatsapp, $reference, $amount, $trackUrl);
            }

            DB::table('orders')->where('id', $order->id)->update(['notify_whatsapp_paid_sent_at' => now()]);
        } catch (Throwable $e) {
            Log::warning('Takeaway WhatsApp payment message failed.', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * The kiosk bill for this order as a PDF (80mm), built the same way as the printed bill.
     */
    private function receiptPdf(int $orderId): string
    {
        $factory = new PrintBillContentFactory;
        $order = Order::query()->with($factory->relations())->findOrFail($orderId);

        return app(PrintRenderServiceInterface::class)->renderToPdf(
            PrintContentType::Bill,
            $factory->resource($order),
            PrinterPaperSize::Paper80mm,
        );
    }
}
