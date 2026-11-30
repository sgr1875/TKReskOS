<?php

namespace Modules\Order\Console\Commands;

use Illuminate\Console\Command;
use Modules\Order\Services\Aggregator\AggregatorOutboxService;

/**
 * Send queued status and menu messages to the platforms. Run it every minute from the scheduler or Task Scheduler.
 */
class AggregatorDispatchCommand extends Command
{
    protected $signature = 'aggregator:dispatch {--limit=50}';

    protected $description = 'Send pending Swiggy / Zomato status and menu messages';

    public function handle(AggregatorOutboxService $outbox): int
    {
        $result = $outbox->dispatchPending((int) $this->option('limit'));
        $this->info("Sent {$result['sent']}, failed {$result['failed']}.");

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
