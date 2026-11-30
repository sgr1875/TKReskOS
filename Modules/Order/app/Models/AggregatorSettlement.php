<?php

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;

class AggregatorSettlement extends Model
{
    protected $table = 'aggregator_settlements';

    protected $guarded = [];

    protected $casts = [
        'business_date' => 'date:Y-m-d',
        'received_amount' => 'decimal:4',
    ];
}
