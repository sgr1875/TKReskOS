<?php

namespace Modules\Delivery\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Support\Eloquent\Model;

class DeliveryPayoutBatch extends Model
{
    protected $table = 'delivery_payout_batches';

    protected $guarded = [];

    protected $casts = [
        'total' => 'decimal:2',
        'period_from' => 'date:Y-m-d',
        'period_to' => 'date:Y-m-d',
        'paid_at' => 'datetime',
    ];

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class, 'rider_id');
    }
}
