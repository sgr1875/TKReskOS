<?php

namespace Modules\Order\Listeners;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Events\OrderUpdateStatus;
use Modules\Order\Services\OrderStatus\OrderStatusLinkService;
use Modules\Sms\Services\WhatsApp\WhatsAppService;
use Throwable;

/**
 * When a website order is completed, sends the customer the item list, the total and the tracking link
 * on WhatsApp, once. Failures are logged and never block the kitchen or billing.
 */
class SendWebsiteOrderCompletedWhatsApp
{
    public function handle(OrderUpdateStatus $event): void
    {
        if ($event->status !== OrderStatus::Completed) {
            return;
        }

        $order = DB::table('orders')->where('id', $event->order->id)
            ->first(['id', 'branch_id', 'source', 'reference_no', 'total', 'notify_whatsapp', 'notify_whatsapp_completed_sent_at']);

        if (! $order || $order->source !== 'website' || $order->notify_whatsapp === null || $order->notify_whatsapp_completed_sent_at !== null) {
            return;
        }

        $whatsapp = app(WhatsAppService::class)->forBranch((int) $order->branch_id);
        if (! $whatsapp->enabled()) {
            return;
        }

        try {
            $lines = DB::table('order_products as op')
                ->leftJoin('products as p', 'p.id', '=', 'op.product_id')
                ->where('op.order_id', $order->id)->orderBy('op.id')
                ->get(['op.quantity', 'op.total', 'p.name']);

            $branch = DB::table('branches')->where('id', $order->branch_id)->value('name');
            $text = self::message(
                branch: self::text($branch) ?: 'our cafe',
                reference: (string) $order->reference_no,
                items: $lines->map(fn ($l) => ['name' => self::text($l->name), 'qty' => (int) $l->quantity, 'total' => (float) $l->total])->all(),
                total: (float) $order->total,
                trackUrl: app(OrderStatusLinkService::class)->url((int) $order->id),
            );

            $whatsapp->sendText(self::whatsappNumber((string) $order->notify_whatsapp), $text);

            DB::table('orders')->where('id', $order->id)->update(['notify_whatsapp_completed_sent_at' => now()]);
        } catch (Throwable $e) {
            Log::warning('Website completed WhatsApp message failed.', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }

    /** Indian mobiles are stored as 10 digits; WhatsApp needs the country code. */
    public static function whatsappNumber(string $stored): string
    {
        $digits = preg_replace('/\D+/', '', $stored) ?? '';

        return strlen($digits) === 10 ? '91'.$digits : $digits;
    }

    /**
     * @param  list<array{name: string, qty: int, total: float}>  $items
     */
    public static function message(string $branch, string $reference, array $items, float $total, string $trackUrl): string
    {
        $lines = array_map(
            fn (array $i) => '• '.$i['qty'].' × '.$i['name'].' — Rs '.number_format($i['total'], 2),
            $items,
        );

        return implode("\n", array_filter([
            '✅ Thank you for ordering from '.$branch.'!',
            'Your order #'.$reference.' is complete.',
            '',
            'Items:',
            ...$lines,
            '',
            'Items total: Rs '.number_format($total, 2),
            '',
            '🔗 Track your order: '.$trackUrl,
        ], fn ($l) => $l !== null));
    }

    private static function text(?string $json): string
    {
        if ($json === null || $json === '') {
            return '';
        }
        $decoded = json_decode($json, true);

        return is_array($decoded) ? (string) ($decoded['en'] ?? reset($decoded) ?: '') : $json;
    }
}
