<?php

namespace Modules\Delivery\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Support\Eloquent\Model;

class Delivery extends Model
{
    public const PENDING = 'pending';

    public const ASSIGNED = 'assigned';

    public const PICKED_UP = 'picked_up';

    public const DELIVERED = 'delivered';

    public const CANCELLED = 'cancelled';

    /** Driver could not hand the order over (customer unreachable, refused). The driver then returns it to the branch. */
    public const FAILED = 'failed';

    public const RETURNED = 'returned';

    public const STATUSES = [self::PENDING, self::ASSIGNED, self::PICKED_UP, self::DELIVERED, self::CANCELLED, self::FAILED, self::RETURNED];

    public const SOURCES = ['whatsapp', 'online', 'customer_app', 'pos'];

    protected $table = 'deliveries';

    protected $guarded = [];

    protected $casts = [
        'order_total' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'cod_collected' => 'decimal:2',
        'is_cod' => 'boolean',
        'assigned_at' => 'datetime',
        'picked_up_at' => 'datetime',
        'delivered_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class, 'rider_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(DeliveryEvent::class, 'delivery_id')->orderBy('id');
    }
}
