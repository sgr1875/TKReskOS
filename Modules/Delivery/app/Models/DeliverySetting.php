<?php

namespace Modules\Delivery\Models;

use Modules\Support\Eloquent\Model;

class DeliverySetting extends Model
{
    protected $table = 'delivery_settings';

    protected $guarded = [];

    protected $casts = [
        'base_km' => 'float',
        'base_fee' => 'float',
        'per_km_fee' => 'float',
        'max_km' => 'float',
        'min_order' => 'float',
        'driver_fee_per_delivery' => 'float',
        'cod_enabled' => 'boolean',
        'areas' => 'array',
    ];

    public const DEFAULTS = [
        'fee_mode' => 'km',
        'base_km' => 2,
        'base_fee' => 20,
        'per_km_fee' => 8,
        'max_km' => 10,
        'min_order' => 0,
        'cod_enabled' => false,
        'driver_fee_per_delivery' => 0,
        'areas' => [],
    ];

    /** The branch's delivery settings, created with the defaults the first time they are read. */
    public static function forBranch(int $branchId): self
    {
        return self::query()->firstOrCreate(['branch_id' => $branchId], self::DEFAULTS);
    }
}
