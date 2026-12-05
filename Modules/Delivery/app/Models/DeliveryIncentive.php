<?php

namespace Modules\Delivery\Models;

use Modules\Support\Eloquent\Model;

/** Branch-wide daily, weekly and monthly targets, each with the bonus paid when it is reached. */
class DeliveryIncentive extends Model
{
    protected $table = 'delivery_incentive_settings';

    protected $guarded = [];

    protected $casts = [
        'daily_target' => 'integer',
        'daily_bonus' => 'decimal:2',
        'weekly_target' => 'integer',
        'weekly_bonus' => 'decimal:2',
        'monthly_target' => 'integer',
        'monthly_bonus' => 'decimal:2',
    ];
}
