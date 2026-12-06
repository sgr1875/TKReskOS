<?php

namespace Modules\Order\Services\WhatsApp;

use Illuminate\Support\Facades\DB;
use Modules\Order\Enums\OrderSource;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Events\OrderUpdateStatus;
use Modules\Order\Events\OrderVoided;
use Modules\Order\Models\Order;

/**
 * Cancels a WhatsApp order that has not been paid. Uses the same events as the POS cancel, so stock is
 * restored and the voided notification goes out. Paid orders must be refunded instead.
 */
class WhatsAppOrderCancel
{
    public const CANCELLABLE_STATUSES = ['pending', 'confirmed', 'preparing', 'ready'];

    /**
     * @param  list<string>  $sources  Order sources this cancel applies to (WhatsApp queue or website list).
     * @return array{status: string, message: string}
     */
    public static function cancel(int $orderId, ?int $userId, array $sources = [OrderSource::Whatsapp->value]): array
    {
        $order = Order::query()->where('id', $orderId)->whereIn('source', $sources)->first();
        if ($order === null) {
            return ['status' => 'not_found', 'message' => 'That order was not found in this list.'];
        }

        if ($order->payment_status->isPaid()) {
            return ['status' => 'paid', 'message' => 'This order is already paid. Refund it from the payments screen instead.'];
        }

        if (! in_array($order->status->value, self::CANCELLABLE_STATUSES, true) || ! $order->cancelIsAllowed()) {
            return ['status' => 'not_allowed', 'message' => "This order cannot be cancelled now (status: {$order->status->value})."];
        }

        $phone = (string) DB::table('wa_payments')->where('order_id', $orderId)->value('phone');
        if ($phone === '') {
            // Website orders always have the customer's number on the order.
            $phone = (string) ($order->notify_whatsapp ?? '');
        }

        DB::transaction(function () use ($order, $userId, $orderId) {
            $order->update(['status' => OrderStatus::Cancelled]);
            DB::table('wa_payments')->where('order_id', $orderId)->update(['status' => 'cancelled', 'updated_at' => now()]);

            event(new OrderUpdateStatus(
                order: $order,
                status: OrderStatus::Cancelled,
                reasonId: null,
                changedById: $userId,
                note: 'Cancelled from WhatsApp orders',
            ));

            event(new OrderVoided(
                order: $order,
                status: OrderStatus::Cancelled,
                reasonId: null,
                changedById: $userId,
                note: 'Cancelled from WhatsApp orders',
            ));
        });

        if ($phone !== '') {
            WhatsAppOrderBot::notifyCancelled((int) $order->branch_id, $phone, (string) $order->reference_no);
        }

        return ['status' => 'cancelled', 'message' => "Order {$order->reference_no} cancelled."];
    }
}
