<?php

namespace Modules\Order\Services\Aggregator;

use DomainException;
use Modules\Order\Enums\AggregatorPlatform;
use Modules\Order\Models\AggregatorOutbox;

/**
 * Sends queued outbound messages through the configured channel.
 * Only the simulator channel exists until partner access is granted.
 */
class AggregatorOutboxService
{
    public const KIND_ORDER_STATUS = 'order_status';

    public const KIND_MENU = 'menu';

    public const MAX_ATTEMPTS = 5;

    public function enqueue(AggregatorPlatform $platform, string $kind, array $payload, ?int $orderId = null): AggregatorOutbox
    {
        return AggregatorOutbox::query()->create([
            'platform' => $platform->value,
            'kind' => $kind,
            'order_id' => $orderId,
            'payload' => $payload,
            'status' => 'pending',
        ]);
    }

    /**
     * @return array{sent: int, failed: int}
     */
    public function dispatchPending(int $limit = 50): array
    {
        $channel = $this->channel();
        $sent = 0;
        $failed = 0;

        AggregatorOutbox::query()
            ->where('status', 'pending')
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (AggregatorOutbox $row) use ($channel, &$sent, &$failed) {
                $row->increment('attempts');
                try {
                    $channel->send(AggregatorPlatform::from($row->platform), $row->kind, $row->payload);
                    $row->update(['status' => 'sent', 'sent_at' => now(), 'last_error' => null]);
                    $sent++;
                } catch (\Throwable $e) {
                    $row->update([
                        'status' => $row->attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending',
                        'last_error' => mb_substr($e->getMessage(), 0, 500),
                    ]);
                    $failed++;
                }
            });

        return ['sent' => $sent, 'failed' => $failed];
    }

    private function channel(): AggregatorChannel
    {
        return match (config('aggregators.channel', 'simulator')) {
            'simulator' => new SimulatorAggregatorChannel,
            default => throw new DomainException('No aggregator channel is configured.'),
        };
    }
}
