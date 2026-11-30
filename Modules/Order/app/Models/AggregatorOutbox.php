<?php

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;

class AggregatorOutbox extends Model
{
    protected $table = 'aggregator_outbox';

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'sent_at' => 'datetime',
    ];
}
