<?php

namespace Modules\Indent\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Branch\Traits\HasBranch;
use Modules\Core\Traits\HasCompany;
use Modules\Support\Eloquent\Model;
use Modules\Support\Traits\HasCreatedBy;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 */
class IndentCostCentre extends Model
{
    use HasBranch, HasCompany, HasCreatedBy, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'department_id',
        'name',
        'code',
        'is_active',
        'created_by',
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
}
