<?php

namespace Modules\Hrms\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Hrms\Services\BranchScope;
use Modules\Hrms\Services\HrmsService;
use Modules\Support\ApiResponse;

/** Which branches each user can see in HR. Empty means all branches. */
class BranchAccessController extends Controller
{
    public function __construct(private HrmsService $hr) {}

    public function users(): JsonResponse
    {
        $access = DB::table('hr_user_branch_access')->get()->groupBy('user_id');
        $rows = DB::table('users')->orderBy('name')->get(['id', 'name', 'email'])->map(fn ($u) => [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email,
            'branch_ids' => isset($access[$u->id]) ? $access[$u->id]->pluck('branch_id')->map(fn ($v) => (int) $v)->values()->all() : [],
        ])->all();

        return ApiResponse::success(['users' => $rows, 'branches' => $this->hr->branches()]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (BranchScope::restricted()) {
            return response()->json(['message' => 'Branch access needs access to all branches.'], 422);
        }
        $d = $request->validate(['branch_ids' => 'present|array', 'branch_ids.*' => 'integer']);
        if (! DB::table('users')->where('id', $id)->exists()) {
            return response()->json(['message' => 'User not found.'], 404);
        }
        $ids = array_values(array_unique(array_map('intval', $d['branch_ids'])));
        $known = DB::table('branches')->whereIn('id', $ids)->pluck('id')->map(fn ($v) => (int) $v)->all();
        if (count($known) !== count($ids)) {
            return response()->json(['message' => 'One or more branches were not found.'], 422);
        }

        DB::transaction(function () use ($id, $ids) {
            DB::table('hr_user_branch_access')->where('user_id', $id)->delete();
            foreach ($ids as $branchId) {
                DB::table('hr_user_branch_access')->insert(['user_id' => $id, 'branch_id' => $branchId, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        $this->hr->audit(1, 'access.save', 'user', $id, $ids === [] ? "User {$id} set to all branches" : 'User '.$id.' branches: '.implode(', ', $ids));

        return ApiResponse::success(['id' => $id, 'branch_ids' => $ids]);
    }
}
