<?php

namespace Modules\Indent\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Branch\Traits\HasBranch;
use Modules\Core\Traits\HasCompany;
use Modules\Indent\Enums\IndentStatus;
use Modules\Indent\Enums\IndentPriority;
use Modules\Support\Eloquent\Model;
use Modules\Support\Traits\HasCreatedBy;

/**
 * @property int $id
 * @property string $number
 * @property IndentStatus $status
 * @property IndentPriority $priority
 * @property int $current_level
 */
class Indent extends Model
{
    use HasBranch, HasCompany, HasCreatedBy, SoftDeletes;

    /**
     * Status and approval fields are changed only by IndentService, which
     * locks the row and records the matching approval history.
     */
    protected $fillable = [
        'branch_id',
        'number',
        'department_id',
        'cost_centre_id',
        'requested_by',
        'issue_store_id',
        'status',
        'priority',
        'indent_date',
        'required_at',
        'purpose',
        'remarks',
        'current_level',
        'submitted_at',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => IndentStatus::class,
            'priority' => IndentPriority::class,
            'indent_date' => 'date',
            'required_at' => 'datetime',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'current_level' => 'integer',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(IndentDepartment::class, 'department_id');
    }

    public function costCentre(): BelongsTo
    {
        return $this->belongsTo(IndentCostCentre::class, 'cost_centre_id');
    }

    public function issueStore(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'issue_store_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(\Modules\User\Models\User::class, 'requested_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(IndentItem::class)->orderBy('id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(IndentApproval::class)->orderBy('id');
    }
}
