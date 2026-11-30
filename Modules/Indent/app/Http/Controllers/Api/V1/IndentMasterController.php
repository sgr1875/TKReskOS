<?php

namespace Modules\Indent\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Branch\Services\BranchAccess\BranchAccessService;
use Modules\Core\Http\Controllers\Controller;
use Modules\Indent\Http\Requests\Api\V1\SaveIndentDepartmentMemberRequest;
use Modules\Indent\Http\Requests\Api\V1\SaveIndentMasterRequest;
use Modules\Indent\Services\IndentMaster\IndentDepartmentMemberService;
use Modules\Indent\Services\IndentMaster\IndentMasterService;
use Modules\Support\ApiResponse;

class IndentMasterController extends Controller
{
    public function __construct(
        protected IndentMasterService $service,
        protected BranchAccessService $branches,
        protected IndentDepartmentMemberService $members,
    ) {}

    /**
     * Department managers and supervisors, and the active users who can be attached.
     */
    public function members(Request $request): JsonResponse
    {
        $branchId = $this->branches->resolve($request->integer('branch_id') ?: null, false);

        return ApiResponse::success(body: $branchId === null
            ? ['members' => [], 'users' => []]
            : $this->members->list($branchId));
    }

    public function attachMember(SaveIndentDepartmentMemberRequest $request): JsonResponse
    {
        $branchId = $this->branches->resolve($request->integer('branch_id') ?: null, true);

        $member = $this->members->attach($branchId, $request->validated(), (int) $request->user()->id);

        return ApiResponse::created(body: $member);
    }

    public function detachMember(Request $request, int $id): JsonResponse
    {
        $branchId = $this->branches->resolve($request->integer('branch_id') ?: null, true);

        $this->members->detach($branchId, $id);

        return ApiResponse::destroyed(destroyed: true);
    }

    /**
     * Records for one master type in the requested branch.
     */
    public function index(Request $request, string $type): JsonResponse
    {
        // Unassigned users pick a branch first; until then there is nothing to list.
        $branchId = $this->branches->resolve($request->integer('branch_id') ?: null, false);

        return ApiResponse::success(body: $branchId === null
            ? collect()
            : $this->service->list($type, $branchId));
    }

    public function store(SaveIndentMasterRequest $request, string $type): JsonResponse
    {
        $branchId = $this->branches->resolve($request->integer('branch_id') ?: null, true);

        $record = $this->service->store($type, $branchId, $request->validated(), (int) $request->user()->id);

        return ApiResponse::created(body: $record);
    }

    public function update(SaveIndentMasterRequest $request, string $type, int $id): JsonResponse
    {
        return ApiResponse::updated(body: $this->service->update($type, $id, $request->validated()));
    }

    public function destroy(string $type, int $id): JsonResponse
    {
        $this->service->destroy($type, $id);

        return ApiResponse::destroyed(destroyed: true);
    }
}
