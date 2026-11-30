<?php

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Maps a platform's item id to a TKRestOS product, per platform.
 */
class AggregatorItemMap extends Model
{
    protected $table = 'aggregator_item_maps';

    protected $guarded = [];
}
