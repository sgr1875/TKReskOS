<?php

namespace Modules\Delivery\Models;

use Modules\Support\Eloquent\Model;

class WebsiteCustomerAddress extends Model
{
    protected $table = 'website_customer_addresses';

    protected $guarded = [];

    protected $casts = [
        'is_default' => 'boolean',
        'lat' => 'float',
        'lng' => 'float',
    ];
}
