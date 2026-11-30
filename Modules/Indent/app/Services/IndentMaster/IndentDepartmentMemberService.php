<?php

namespace Modules\Indent\Services\IndentMaster;

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Indent\Models\IndentDepartmentMember;
use Modules\User\Models\User;

/**
 * Attaches users to departments as manager or supervisor, scoped to one branch.
 */
class IndentDepartmentMemberService
{
    /**
     * @return array{members: Collection, users: Collection}
     */
    public function list(int $branchId): array
    {
        $members = IndentDepartmentMember::query()
            ->with(['department:id,name,code', 'user:id,name'])
            ->where('branch_id', $branchId)
            ->get()
            ->map(fn (IndentDepartmentMember $m) => [
                'id' => $m->id,
                'department_id' => $m->department_id,
                'department' => $m->department?->name,
                'user_id' => $m->user_id,
                'user' => $m->user?->name,
                'role' => $m->role,
            ])
            ->sortBy([['department', 'asc'], ['user', 'asc']])
            ->values();

        $users = User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return ['members' => $members, 'users' => $users];
    }

    /**
     * @param  array{department_id: int, user_id: int, role: string}  $data
     */
    public function attach(int $branchId, array $data, int $actorId): IndentDepartmentMember
    {
        $this->assertDepartment($branchId, (int) $data['department_id']);

        $member = IndentDepartmentMember::query()->updateOrCreate(
            ['department_id' => (int) $data['department_id'], 'user_id' => (int) $data['user_id']],
            ['branch_id' => $branchId, 'role' => $data['role'], 'created_by' => $actorId],
        );

        return $member->refresh();
    }

    public function detach(int $branchId, int $id): void
    {
        IndentDepartmentMember::query()
            ->where('branch_id', $branchId)
            ->findOrFail($id)
            ->delete();
    }

    private function assertDepartment(int $branchId, int $departmentId): void
    {
        $exists = \Modules\Indent\Models\IndentDepartment::query()
            ->withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->whereKey($departmentId)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages(['department_id' => ['Choose a department from this branch.']]);
        }
    }
}
