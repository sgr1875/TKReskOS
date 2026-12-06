<?php

namespace Modules\Product\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/** A cooking style shown in the storefront sidebar (North Indian, South Indian, Continental...). */
class Cuisine extends Model
{
    protected $fillable = ['name', 'slug', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    protected static function booted(): void
    {
        static::saving(function (Cuisine $c) {
            if (! $c->slug) {
                $c->slug = Str::slug($c->name);
            }
        });
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_cuisine', 'cuisine_id', 'product_id');
    }
}
