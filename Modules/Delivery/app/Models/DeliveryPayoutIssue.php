<?php

namespace Modules\Delivery\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Support\Eloquent\Model;

class DeliveryPayoutIssue extends Model
{
    public const OPEN = 'open';

    public const RESOLVED = 'resolved';

    protected $table = 'delivery_payout_issues';

    protected $guarded = [];

    protected $casts = [
        'resolved_at' => 'datetime',
    ];

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class, 'rider_id');
    }
}
