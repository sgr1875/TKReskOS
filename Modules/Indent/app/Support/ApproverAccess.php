<?php

namespace Modules\Indent\Support;

use Modules\Indent\Models\IndentDepartmentMember;
use Modules\User\Models\User;

/**
 * Decides whether a user may act on an indent at one approval level.
 *
 * A user may act if they hold the level's permission. At the department approval level, a user
 * attached to the indent's department as manager or supervisor may also act, even without the
 * permission. Other levels are never opened by department membership.
 */
class ApproverAccess
{
    public const DEPARTMENT_PERMISSION = 'admin.indent_approval_department.approve';

    /**
     * @param  array{name: string, permission: string}|null  $levelConfig
     */
    public static function canApproveLevel(User $user, ?array $levelConfig, ?int $departmentId): bool
    {
        if ($levelConfig === null) {
            return false;
        }

        if ($user->can($levelConfig['permission'])) {
            return true;
        }

        return $levelConfig['permission'] === self::DEPARTMENT_PERMISSION
            && $departmentId !== null
            && IndentDepartmentMember::query()
                ->where('department_id', $departmentId)
                ->where('user_id', $user->id)
                ->exists();
    }
}
