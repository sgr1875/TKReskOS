<?php

namespace Modules\Indent\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Indent\Enums\IndentDecision;
use Modules\Support\Eloquent\Model;

/**
 * Append-only: decisions are never edited, a correction is a new decision.
 *
 * @property int $id
 * @property int $indent_id
 * @property int $level
 * @property IndentDecision $action
 */
class IndentApproval extends Model
{
    protected $fillable = [
        'indent_id',
        'level',
        'action',
        'actor_id',
        'remarks',
        'lines',
    ];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'action' => IndentDecision::class,
            'lines' => 'array',
        ];
    }

    public function indent(): BelongsTo
    {
        return $this->belongsTo(Indent::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(\Modules\User\Models\User::class, 'actor_id');
    }
}
