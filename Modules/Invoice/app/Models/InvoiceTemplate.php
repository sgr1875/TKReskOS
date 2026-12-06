<?php

namespace Modules\Invoice\Models;

use Carbon\Carbon;
use Modules\Support\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $paper_size
 * @property array<string, mixed> $layout
 * @property bool $is_default
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class InvoiceTemplate extends Model
{
    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'name',
        'paper_size',
        'layout',
        'is_default',
    ];

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'layout' => 'array',
            'is_default' => 'boolean',
        ];
    }
}
