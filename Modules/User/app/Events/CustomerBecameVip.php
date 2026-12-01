<?php

namespace Modules\User\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\User\Models\User;

/** Fired when a customer is switched to VIP (or created as VIP). */
class CustomerBecameVip
{
    use Dispatchable;

    public function __construct(public User $customer) {}
}
