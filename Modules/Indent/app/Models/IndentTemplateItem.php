<?php

namespace Modules\Indent\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Support\Eloquent\Model;

/**
 * @property int $id
 * @property int $template_id
 * @property int $ingredient_id
 * @property string $default_qty
 */
class IndentTemplateItem extends Model
{
    protected $fillable = [
        'template_id',
        'ingredient_id',
        'unit_id',
        'default_qty',
        'remarks',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(IndentTemplate::class, 'template_id');
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(\Modules\Inventory\Models\Ingredient::class, 'ingredient_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\Modules\Inventory\Models\Unit::class, 'unit_id');
    }
}
