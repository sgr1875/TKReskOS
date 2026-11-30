<?php

namespace Modules\Indent\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Branch\Traits\HasBranch;
use Modules\Core\Traits\HasCompany;
use Modules\Support\Eloquent\Model;
use Modules\Support\Traits\HasCreatedBy;

/**
 * A saved item list for one department. Users load it into a new indent as a starting point.
 *
 * @property int $id
 * @property int $department_id
 * @property string $name
 * @property bool $is_active
 */
class IndentTemplate extends Model
{
    use HasBranch, HasCompany, HasCreatedBy, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'department_id',
        'name',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(IndentDepartment::class, 'department_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(IndentTemplateItem::class, 'template_id');
    }
}
