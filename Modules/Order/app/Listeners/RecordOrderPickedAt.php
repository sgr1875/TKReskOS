<?php

namespace Modules\Order\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Events\OrderUpdateStatus;

/**
 * Stamps when an order was picked (served or completed). The customer status link expires a few
 * minutes after this time. Only the first pick is recorded.
 */
class RecordOrderPickedAt
{
    public function handle(OrderUpdateStatus $event): void
    {
        if (! in_array($event->status, [OrderStatus::Served, OrderStatus::Completed], true)) {
            return;
        }

        DB::table('orders')
            ->where('id', $event->order->id)
            ->whereNull('picked_at')
            ->update(['picked_at' => now()]);
    }
}
