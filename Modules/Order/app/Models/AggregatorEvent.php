<?php

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One inbound aggregator event. Stored once per (platform, event_id) so retries cannot create a second order.
 */
class AggregatorEvent extends Model
{
    protected $table = 'aggregator_events';

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
    ];
}
