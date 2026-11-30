<?php

namespace Modules\Order\Services\Aggregator;

use Illuminate\Support\Facades\File;
use Modules\Order\Enums\AggregatorPlatform;

/**
 * Stand-in for the platform: appends each outbound message to storage/logs/aggregator-simulator.log.
 */
class SimulatorAggregatorChannel implements AggregatorChannel
{
    public function send(AggregatorPlatform $platform, string $kind, array $payload): void
    {
        File::ensureDirectoryExists(storage_path('logs'));
        File::append(
            storage_path('logs/aggregator-simulator.log'),
            json_encode([
                'at' => now()->toIso8601String(),
                'platform' => $platform->value,
                'kind' => $kind,
                'payload' => $payload,
            ], JSON_UNESCAPED_UNICODE).PHP_EOL,
        );
    }
}
