<?php

namespace Modules\Delivery\Models;

use Modules\Support\Eloquent\Model;

/** A customised WhatsApp message for drivers. The body is HTML from the editor. */
class DeliveryMessageTemplate extends Model
{
    protected $table = 'delivery_message_templates';

    protected $guarded = [];
}
