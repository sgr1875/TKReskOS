<?php

namespace Modules\Order\Services\Aggregator;

use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Order\Enums\AggregatorPlatform;
use Modules\Order\Models\AggregatorEvent;
use Modules\Order\Models\AggregatorItemMap;
use Modules\Order\Services\Kiosk\KioskOrderService;
use Throwable;

/**
 * Turns one Swiggy / Zomato event into a TKRestOS order.
 *
 * Event contract used until partner documentation is available (see docs/implementation):
 *   event_id, type ('order.new' | other), platform_order_id, outlet_id (branch id),
 *   items: [{external_item_id, qty}]
 *
 * Only 'order.new' creates an order. Other types are stored and marked ignored.
 * Platform orders are prepaid by the platform, so they reach the kitchen without a POS payment.
 */
class AggregatorOrderService
{
    public const TYPE_NEW_ORDER = 'order.new';

    public function __construct(private KioskOrderService $orders) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: string, event_id: string, order_id?: int|null, error?: string}
     */
    public function receive(AggregatorPlatform $platform, array $payload): array
    {
        $eventId = trim((string) ($payload['event_id'] ?? ''));
        if ($eventId === '') {
            return ['status' => 'failed', 'event_id' => '', 'error' => 'event_id is required.'];
        }

        $type = (string) ($payload['type'] ?? '');
        $event = AggregatorEvent::query()->firstOrCreate(
            ['platform' => $platform->value, 'event_id' => $eventId],
            [
                'type' => $type,
                'platform_order_id' => isset($payload['platform_order_id']) ? (string) $payload['platform_order_id'] : null,
                'status' => 'received',
                'payload' => $payload,
            ],
        );

        if (! $event->wasRecentlyCreated) {
            return ['status' => 'duplicate', 'event_id' => $eventId, 'order_id' => $event->order_id];
        }

        if ($type !== self::TYPE_NEW_ORDER) {
            $event->update(['status' => 'ignored']);

            return ['status' => 'ignored', 'event_id' => $eventId];
        }

        try {
            $orderId = $this->createOrder($platform, $payload);
            $event->update(['status' => 'processed', 'order_id' => $orderId]);

            return ['status' => 'processed', 'event_id' => $eventId, 'order_id' => $orderId];
        } catch (Throwable $e) {
            // Domain messages are safe to show (unmapped items, closed session). Anything else gets a generic message.
            $message = $e instanceof DomainException ? $e->getMessage() : 'Could not create the order.';
            if (! $e instanceof DomainException) {
                report($e);
            }
            $event->update(['status' => 'failed', 'error' => $message]);

            return ['status' => 'failed', 'event_id' => $eventId, 'error' => $message];
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function createOrder(AggregatorPlatform $platform, array $payload): int
    {
        $branchId = (int) ($payload['outlet_id'] ?? 0);
        $menuId = DB::table('menus')->where('branch_id', $branchId)->orderBy('id')->value('id');
        if (! $menuId) {
            throw new DomainException('This outlet has no menu.');
        }

        $items = $this->mappedItems($platform, $payload['items'] ?? []);

        $result = DB::transaction(fn () => $this->orders->place(
            branchId: $branchId,
            menuId: (int) $menuId,
            type: 'takeaway',
            items: $items,
            source: $platform->value,
            sendToKitchen: true,
        ));

        return (int) $result['id'];
    }

    /**
     * @return list<array{product_id: int, qty: int}>
     */
    private function mappedItems(AggregatorPlatform $platform, mixed $lines): array
    {
        if (! is_array($lines) || $lines === []) {
            throw new DomainException('The order has no items.');
        }

        $items = [];
        $unmapped = [];
        foreach ($lines as $line) {
            $externalId = trim((string) ($line['external_item_id'] ?? ''));
            $productId = $externalId === ''
                ? null
                : AggregatorItemMap::query()
                    ->where('platform', $platform->value)
                    ->where('external_item_id', $externalId)
                    ->value('product_id');

            if ($productId === null) {
                $unmapped[] = $externalId !== '' ? $externalId : '(blank)';

                continue;
            }

            $items[] = ['product_id' => (int) $productId, 'qty' => max(1, (int) ($line['qty'] ?? 1))];
        }

        if ($unmapped !== []) {
            throw new DomainException('Unmapped items: '.implode(', ', array_unique($unmapped)).'. Map them before accepting orders.');
        }

        return $items;
    }
}
