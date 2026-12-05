<?php

namespace Modules\Delivery\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Support\Eloquent\Model;

/** Cash a driver hands back to the branch from collected cash-on-delivery orders. */
class DeliveryCodHandover extends Model
{
    protected $table = 'delivery_cod_handovers';

    protected $guarded = [];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class, 'rider_id');
    }
}
