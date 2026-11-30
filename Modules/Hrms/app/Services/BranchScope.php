<?php

namespace Modules\Hrms\Services;

use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Branch isolation for HR data. A user with no rows in hr_user_branch_access sees every branch (the
 * default, so existing admins keep full access). A user with rows sees only employees in those branches.
 * Employees with no branch are visible only to unrestricted users. Enforced here, not in the UI.
 */
class BranchScope
{
    /** Branch ids the signed-in user may use, or null when unrestricted. */
    public static function branchIds(): ?array
    {
        $userId = Auth::id();
        if ($userId === null) {
            return null;
        }
        $ids = DB::table('hr_user_branch_access')->where('user_id', $userId)->pluck('branch_id')->map(fn ($v) => (int) $v)->all();

        return $ids === [] ? null : $ids;
    }

    public static function restricted(): bool
    {
        return self::branchIds() !== null;
    }

    public static function allowsBranch(?int $branchId): bool
    {
        $ids = self::branchIds();

        return $ids === null || ($branchId !== null && in_array($branchId, $ids, true));
    }

    /** Employees of the company the user may see. */
    public static function employeeQuery(int $companyId): Builder
    {
        $q = DB::table('hr_employees')->where('company_id', $companyId);
        $ids = self::branchIds();
        if ($ids !== null) {
            $q->whereIn('branch_id', $ids);
        }

        return $q;
    }

    /** Subquery of employee ids the user may see, for whereIn on any table with an employee_id column. */
    public static function employeeIds(int $companyId): Builder
    {
        return self::employeeQuery($companyId)->select('id');
    }

    public static function allowsEmployee(int $companyId, int $employeeId): bool
    {
        return self::employeeQuery($companyId)->where('id', $employeeId)->exists();
    }

    /** Throws the same message as a missing employee, so another branch's employee is not revealed. */
    public static function requireEmployee(int $companyId, int $employeeId): void
    {
        if (! self::allowsEmployee($companyId, $employeeId)) {
            throw new DomainException('Employee not found.');
        }
    }

    public static function denyRestricted(string $what): void
    {
        if (self::restricted()) {
            throw new DomainException($what.' needs access to all branches.');
        }
    }
}
