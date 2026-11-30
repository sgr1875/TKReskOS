<?php

namespace Modules\Indent\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Indent\Enums\IndentItemStatus;
use Modules\Support\Eloquent\Model;

/**
 * @property int $id
 * @property int $indent_id
 * @property int $ingredient_id
 * @property string $requested_qty
 * @property string|null $approved_qty
 * @property IndentItemStatus $status
 */
class IndentItem extends Model
{
    protected $fillable = [
        'indent_id',
        'ingredient_id',
        'unit_id',
        'requested_qty',
        'approved_qty',
        'reserved_qty',
        'issued_qty',
        'received_qty',
        'returned_qty',
        'short_qty',
        'status',
        'reject_reason',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'requested_qty' => 'decimal:3',
            'approved_qty' => 'decimal:3',
            'reserved_qty' => 'decimal:3',
            'issued_qty' => 'decimal:3',
            'received_qty' => 'decimal:3',
            'returned_qty' => 'decimal:3',
            'short_qty' => 'decimal:3',
            'status' => IndentItemStatus::class,
        ];
    }

    public function indent(): BelongsTo
    {
        return $this->belongsTo(Indent::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(\Modules\Inventory\Models\Ingredient::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\Modules\Inventory\Models\Unit::class);
    }
}
