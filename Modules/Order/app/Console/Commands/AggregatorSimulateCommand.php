<?php

namespace Modules\Order\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Modules\Order\Enums\AggregatorPlatform;
use Modules\Order\Models\AggregatorItemMap;
use Modules\Order\Services\Aggregator\AggregatorOrderService;

/**
 * Simulate a Swiggy / Zomato new-order event for testing. No platform account is needed.
 * It runs the same intake as the real webhook (minus the HTTP signature check, which the tests cover).
 */
class AggregatorSimulateCommand extends Command
{
    protected $signature = 'aggregator:simulate {platform : swiggy or zomato} {outlet_id : TKRestOS branch id} {--items=2 : mapped items to include}';

    protected $description = 'Simulate a Swiggy / Zomato order for testing (uses the mapped items)';

    public function handle(AggregatorOrderService $service): int
    {
        $platform = AggregatorPlatform::tryFrom((string) $this->argument('platform'));
        if ($platform === null) {
            $this->error('Platform must be swiggy or zomato.');

            return self::FAILURE;
        }

        $mappings = AggregatorItemMap::query()
            ->where('platform', $platform->value)
            ->limit(max(1, (int) $this->option('items')))
            ->get();
        if ($mappings->isEmpty()) {
            $this->error('No items are mapped for '.$platform->value.'. Run aggregator:map first.');

            return self::FAILURE;
        }

        $payload = [
            'event_id' => 'sim-'.Str::uuid(),
            'type' => AggregatorOrderService::TYPE_NEW_ORDER,
            'platform_order_id' => strtoupper($platform->value).'-SIM-'.random_int(1000, 9999),
            'outlet_id' => (int) $this->argument('outlet_id'),
            'items' => $mappings->map(fn ($map) => [
                'external_item_id' => $map->external_item_id,
                'qty' => 1,
            ])->values()->all(),
        ];

        $result = $service->receive($platform, $payload);
        $this->line(json_encode($result, JSON_PRETTY_PRINT));

        return $result['status'] === 'processed' ? self::SUCCESS : self::FAILURE;
    }
}
