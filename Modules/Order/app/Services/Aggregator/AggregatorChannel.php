<?php

namespace Modules\Order\Services\Aggregator;

use Modules\Order\Enums\AggregatorPlatform;

/**
 * How outbound messages reach a platform. The simulator writes them to a log instead.
 */
interface AggregatorChannel
{
    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws \Throwable when the platform does not accept the message
     */
    public function send(AggregatorPlatform $platform, string $kind, array $payload): void;
}
