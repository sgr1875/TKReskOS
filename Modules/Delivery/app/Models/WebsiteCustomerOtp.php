<?php

namespace Modules\Delivery\Models;

use Modules\Support\Eloquent\Model;

class WebsiteCustomerOtp extends Model
{
    protected $table = 'website_customer_otps';

    protected $guarded = [];

    protected $hidden = ['code_hash'];

    protected $casts = [
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];
}
