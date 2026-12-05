<?php

namespace Modules\Delivery\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Support\Eloquent\Model;

class DeliveryPeakSurcharge extends Model
{
    public const FIXED = 'fixed';

    public const PERCENT = 'percent';

    protected $table = 'delivery_peak_surcharges';

    protected $guarded = [];

    protected $casts = [
        'weekdays' => 'array',
        'amount' => 'decimal:2',
        'is_active' => 'boolean',
    ];
}
