<?php

namespace Modules\Order\Listeners;

use Modules\Order\Enums\AggregatorPlatform;
use Modules\Order\Events\OrderUpdateStatus;
use Modules\Order\Models\AggregatorEvent;
use Modules\Order\Services\Aggregator\AggregatorOutboxService;

/**
 * Tells the platform when a platform order changes status (confirmed, preparing, ready, completed...).
 */
class QueueAggregatorStatus
{
    public function __construct(private AggregatorOutboxService $outbox) {}

    public function handle(OrderUpdateStatus $event): void
    {
        $platform = AggregatorPlatform::tryFrom((string) $event->order->source?->value);
        if ($platform === null) {
            return;
        }

        $platformOrderId = AggregatorEvent::query()
            ->where('platform', $platform->value)
            ->where('order_id', $event->order->id)
            ->value('platform_order_id');

        $this->outbox->enqueue($platform, AggregatorOutboxService::KIND_ORDER_STATUS, [
            'platform_order_id' => $platformOrderId,
            'order_reference' => $event->order->reference_no,
            'status' => $event->status->value,
        ], $event->order->id);
    }
}
