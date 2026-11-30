<?php

namespace Modules\Indent\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Branch\Traits\HasBranch;
use Modules\Core\Traits\HasCompany;
use Modules\Indent\Enums\StockLocationType;
use Modules\Support\Eloquent\Model;
use Modules\Support\Traits\HasCreatedBy;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property StockLocationType $type
 * @property bool $is_active
 */
class StockLocation extends Model
{
    use HasBranch, HasCompany, HasCreatedBy, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'type',
        'department_id',
        'name',
        'code',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => StockLocationType::class,
            'is_active' => 'boolean',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(IndentDepartment::class, 'department_id');
    }
}
