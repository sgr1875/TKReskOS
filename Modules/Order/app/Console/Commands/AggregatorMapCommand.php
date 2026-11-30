<?php

namespace Modules\Order\Console\Commands;

use Illuminate\Console\Command;
use Modules\Order\Enums\AggregatorPlatform;
use Modules\Order\Models\AggregatorItemMap;

/**
 * Map a platform's item id to a TKRestOS product. Needed before that item can be accepted.
 */
class AggregatorMapCommand extends Command
{
    protected $signature = 'aggregator:map {platform : swiggy or zomato} {external_item_id} {product_id : TKRestOS product id}';

    protected $description = 'Map a Swiggy / Zomato item id to a TKRestOS product';

    public function handle(): int
    {
        $platform = AggregatorPlatform::tryFrom((string) $this->argument('platform'));
        if ($platform === null) {
            $this->error('Platform must be swiggy or zomato.');

            return self::FAILURE;
        }

        AggregatorItemMap::query()->updateOrCreate(
            ['platform' => $platform->value, 'external_item_id' => (string) $this->argument('external_item_id')],
            ['product_id' => (int) $this->argument('product_id')],
        );

        $this->info("Mapped {$platform->value} item {$this->argument('external_item_id')} to product {$this->argument('product_id')}.");

        return self::SUCCESS;
    }
}
