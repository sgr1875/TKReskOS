<?php

namespace Modules\Order\Console\Commands;

use Illuminate\Console\Command;
use Modules\Order\Enums\AggregatorPlatform;
use Modules\Order\Models\AggregatorItemMap;
use Modules\Order\Services\Aggregator\AggregatorOutboxService;

/**
 * Queue the mapped products (with prices) for one platform as a menu update.
 */
class AggregatorSyncMenuCommand extends Command
{
    protected $signature = 'aggregator:sync-menu {platform : swiggy or zomato}';

    protected $description = 'Queue the mapped menu items and prices for a Swiggy / Zomato menu update';

    public function handle(AggregatorOutboxService $outbox): int
    {
        $platform = AggregatorPlatform::tryFrom((string) $this->argument('platform'));
        if ($platform === null) {
            $this->error('Platform must be swiggy or zomato.');

            return self::FAILURE;
        }

        $items = AggregatorItemMap::query()
            ->where('platform', $platform->value)
            ->join('products', 'products.id', '=', 'aggregator_item_maps.product_id')
            ->get([
                'aggregator_item_maps.external_item_id',
                'products.id as product_id',
                'products.price',
                'products.swiggy_price',
                'products.zomato_price',
            ]);

        $platformPriceColumn = $platform->value.'_price';

        $outbox->enqueue($platform, AggregatorOutboxService::KIND_MENU, [
            'items' => $items->map(fn ($row) => [
                'external_item_id' => $row->external_item_id,
                'product_id' => (int) $row->product_id,
                // Platform-specific price when set, otherwise the product price.
                'price' => (string) ($row->{$platformPriceColumn} ?? $row->price),
            ])->values()->all(),
        ]);

        $this->info("Queued menu update with {$items->count()} items for {$platform->value}.");

        return self::SUCCESS;
    }
}
