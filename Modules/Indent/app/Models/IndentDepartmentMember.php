<?php

namespace Modules\Indent\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Branch\Traits\HasBranch;
use Modules\Support\Eloquent\Model;
use Modules\Support\Traits\HasCreatedBy;
use Modules\User\Models\User;

/**
 * A user attached to a department as its manager or supervisor. Attached users can approve
 * indents for that department at the department approval level.
 *
 * @property int $id
 * @property int $department_id
 * @property int $user_id
 * @property string $role
 */
class IndentDepartmentMember extends Model
{
    use HasBranch, HasCreatedBy;

    public const ROLE_MANAGER = 'manager';

    public const ROLE_SUPERVISOR = 'supervisor';

    public const ROLES = [self::ROLE_MANAGER, self::ROLE_SUPERVISOR];

    protected $fillable = [
        'branch_id',
        'department_id',
        'user_id',
        'role',
        'created_by',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(IndentDepartment::class, 'department_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
