<?php

namespace Modules\Delivery\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Support\Eloquent\Model;

/** One earning line per delivered order. Voided lines stay for the audit trail but do not count. */
class DeliveryDriverEarning extends Model
{
    public const PENDING = 'pending';

    public const VOIDED = 'voided';

    protected $table = 'delivery_driver_earnings';

    protected $guarded = [];

    protected $casts = [
        'amount' => 'decimal:2',
        'voided_at' => 'datetime',
    ];

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class, 'rider_id');
    }

    public function payoutBatch(): BelongsTo
    {
        return $this->belongsTo(DeliveryPayoutBatch::class, 'payout_batch_id');
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class, 'delivery_id');
    }
}
