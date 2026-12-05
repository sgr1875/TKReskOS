<?php

namespace Modules\Delivery\Models;

use Modules\Support\Eloquent\Model;

class DeliveryOtp extends Model
{
    public const SIGNUP = 'signup';

    public const PIN_RESET = 'pin_reset';

    protected $table = 'delivery_otps';

    protected $guarded = [];

    protected $hidden = ['code_hash', 'pin_hash'];

    protected $casts = [
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];
}
