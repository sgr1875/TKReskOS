<?php

namespace Modules\Delivery\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Support\Eloquent\Model;

class DeliveryEvent extends Model
{
    public $timestamps = false;

    protected $table = 'delivery_events';

    protected $guarded = [];

    protected $casts = ['created_at' => 'datetime'];

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class, 'delivery_id');
    }
}
