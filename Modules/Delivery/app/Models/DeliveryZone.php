<?php

namespace Modules\Delivery\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Support\Eloquent\Model;

class DeliveryZone extends Model
{
    protected $table = 'delivery_zones';

    protected $guarded = [];

    protected $casts = [
        'center_lat' => 'float',
        'center_lng' => 'float',
        'radius_km' => 'float',
        'polygon' => 'array',
        'fee' => 'decimal:2',
        'is_active' => 'boolean',
    ];
}
