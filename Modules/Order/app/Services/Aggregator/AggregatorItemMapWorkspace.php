<?php

namespace Modules\Order\Services\Aggregator;

use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Order\Models\AggregatorEvent;
use Modules\Order\Models\AggregatorItemMap;
use Modules\Product\Models\Product;

/**
 * Menu mapping workspace for Swiggy and Zomato. One row per active product, with the platform item id
 * for each platform. Saving validates every change first, then applies them all in one transaction.
 */
class AggregatorItemMapWorkspace
{
    public const PLATFORMS = ['swiggy', 'zomato'];

    /** @return array{products: list<array<string, mixed>>, summary: array<string, int>} */
    public static function workspace(): array
    {
        $products = Product::query()
            ->forSale()
            ->where('is_active', 1)
            ->orderBy('name')
            ->get(['id', 'menu_id', 'name', 'price', 'swiggy_price', 'zomato_price']);

        $maps = AggregatorItemMap::query()
            ->whereIn('product_id', $products->pluck('id'))
            ->get(['product_id', 'platform', 'external_item_id'])
            ->groupBy('product_id');

        $rows = [];
        $summary = ['products' => $products->count(), 'swiggy_mapped' => 0, 'zomato_mapped' => 0];
        foreach ($products as $product) {
            $byPlatform = $maps->get($product->id, collect())->keyBy('platform');
            $row = [
                'product_id' => (int) $product->id,
                'name' => (string) $product->name,
                'price' => self::amount($product->price),
                'swiggy_price' => self::amount($product->swiggy_price),
                'zomato_price' => self::amount($product->zomato_price),
            ];
            foreach (self::PLATFORMS as $platform) {
                $externalId = $byPlatform->get($platform)?->external_item_id;
                $row[$platform.'_external_id'] = $externalId;
                if ($externalId !== null) {
                    $summary[$platform.'_mapped']++;
                }
            }
            $rows[] = $row;
        }

        return ['products' => $rows, 'summary' => $summary];
    }

    /**
     * Platform items that blocked at least one order and still have no mapping. Built from the payloads of
     * recent failed events, so each entry shows how many orders and units it blocked.
     *
     * @return list<array{platform: string, external_item_id: string, orders: int, qty: int, last_seen: ?string, sample_orders: list<string>}>
     */
    public static function unmapped(int $scanLimit = 500): array
    {
        $events = AggregatorEvent::query()
            ->where('status', 'failed')
            ->where('error', 'like', 'Unmapped items:%')
            ->orderByDesc('id')
            ->limit($scanLimit)
            ->get(['id', 'platform', 'platform_order_id', 'payload', 'created_at']);

        $found = [];
        foreach ($events as $event) {
            $payload = is_array($event->payload) ? $event->payload : (json_decode((string) $event->payload, true) ?: []);
            $seenInThisOrder = [];
            foreach (($payload['items'] ?? []) as $line) {
                $externalId = trim((string) ($line['external_item_id'] ?? ''));
                if ($externalId === '') {
                    continue;
                }
                $k = $event->platform.'|'.$externalId;
                $found[$k] ??= [
                    'platform' => (string) $event->platform,
                    'external_item_id' => $externalId,
                    'orders' => 0,
                    'qty' => 0,
                    'last_seen' => null,
                    'sample_orders' => [],
                ];
                $found[$k]['qty'] += max(1, (int) ($line['qty'] ?? 1));
                if (! isset($seenInThisOrder[$k])) {
                    $found[$k]['orders']++;
                    $seenInThisOrder[$k] = true;
                    if (count($found[$k]['sample_orders']) < 3 && $event->platform_order_id) {
                        $found[$k]['sample_orders'][] = (string) $event->platform_order_id;
                    }
                }
                $seen = $event->created_at?->toIso8601String();
                if ($seen !== null && ($found[$k]['last_seen'] === null || $seen > $found[$k]['last_seen'])) {
                    $found[$k]['last_seen'] = $seen;
                }
            }
        }

        // Drop anything that has been mapped since the order was rejected.
        $mapped = AggregatorItemMap::query()->get(['platform', 'external_item_id'])
            ->mapWithKeys(fn ($m) => [$m->platform.'|'.$m->external_item_id => true]);
        $open = array_values(array_filter(
            $found,
            fn ($row) => ! $mapped->has($row['platform'].'|'.$row['external_item_id']),
        ));

        usort($open, fn ($a, $b) => $b['orders'] <=> $a['orders'] ?: strcmp($a['external_item_id'], $b['external_item_id']));

        return $open;
    }

    /**
     * @param  list<array{product_id: int, platform: string, external_item_id: ?string}>  $changes
     * @return array{saved: int, cleared: int}
     *
     * @throws DomainException with a message listing every conflict; nothing is saved when there is one.
     */
    public static function save(array $changes): array
    {
        $problems = [];
        $productIds = Product::query()->where('is_active', 1)->get(['id', 'menu_id'])->pluck('id')->map(fn ($id) => (int) $id)->all();

        foreach ($changes as $change) {
            $productId = (int) $change['product_id'];
            $platform = (string) $change['platform'];
            $externalId = trim((string) ($change['external_item_id'] ?? ''));

            if (! in_array($platform, self::PLATFORMS, true)) {
                $problems[] = "Unknown platform: {$platform}.";

                continue;
            }
            if (! in_array($productId, $productIds, true)) {
                $problems[] = "Product {$productId} is not an active product.";

                continue;
            }
            if ($externalId === '') {
                continue;
            }
            if (mb_strlen($externalId) > 120) {
                $problems[] = "Item id for product {$productId} is longer than 120 characters.";

                continue;
            }

            // The same platform item id cannot point at two products.
            $holder = AggregatorItemMap::query()
                ->where('platform', $platform)
                ->where('external_item_id', $externalId)
                ->value('product_id');
            if ($holder !== null && (int) $holder !== $productId && ! self::isBeingMovedAway($changes, (int) $holder, $platform, $externalId)) {
                $problems[] = "{$platform} item id {$externalId} is already used by product {$holder}.";
            }
        }

        if ($problems !== []) {
            throw new DomainException(implode(' ', array_unique($problems)));
        }

        $saved = 0;
        $cleared = 0;
        DB::transaction(function () use ($changes, &$saved, &$cleared) {
            foreach ($changes as $change) {
                $productId = (int) $change['product_id'];
                $platform = (string) $change['platform'];
                $externalId = trim((string) ($change['external_item_id'] ?? ''));

                // One item id per product per platform: the previous id for this platform is replaced.
                AggregatorItemMap::query()->where('product_id', $productId)->where('platform', $platform)->delete();

                if ($externalId === '') {
                    $cleared++;

                    continue;
                }

                AggregatorItemMap::query()->where('platform', $platform)->where('external_item_id', $externalId)->delete();
                AggregatorItemMap::query()->create([
                    'platform' => $platform,
                    'external_item_id' => $externalId,
                    'product_id' => $productId,
                ]);
                $saved++;
            }
        });

        return ['saved' => $saved, 'cleared' => $cleared];
    }

    /** Product prices are Money values; the page needs a plain number, or null when there is no price. */
    private static function amount(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof \Modules\Support\Money) {
            return (float) $value->amount();
        }

        return (float) $value;
    }

    /** True when the id's current holder is also being changed in this save (so the id is moving, not duplicated). */
    private static function isBeingMovedAway(array $changes, int $holderProductId, string $platform, string $externalId): bool
    {
        foreach ($changes as $change) {
            if ((int) $change['product_id'] === $holderProductId && $change['platform'] === $platform) {
                $newId = trim((string) ($change['external_item_id'] ?? ''));

                return $newId !== $externalId;
            }
        }

        return false;
    }
}
