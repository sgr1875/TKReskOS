<?php

namespace Modules\Indent\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Branch\Services\BranchAccess\BranchAccessService;
use Modules\Core\Http\Controllers\Controller;
use Modules\Indent\Http\Requests\Api\V1\SaveIndentTemplateRequest;
use Modules\Indent\Services\IndentTemplate\IndentTemplateService;
use Modules\Support\ApiResponse;

class IndentTemplateController extends Controller
{
    public function __construct(
        protected IndentTemplateService $service,
        protected BranchAccessService $branches,
    ) {}

    /**
     * Templates for the branch, optionally one department. Unassigned users see nothing until they pick a branch.
     */
    public function index(Request $request): JsonResponse
    {
        $branchId = $this->branches->resolve($request->integer('branch_id') ?: null, false);

        return ApiResponse::success(body: $branchId === null
            ? collect()
            : $this->service->list($branchId, $request->integer('department_id') ?: null));
    }

    public function show(int $id): JsonResponse
    {
        return ApiResponse::success(body: $this->service->find($id));
    }

    public function store(SaveIndentTemplateRequest $request): JsonResponse
    {
        $branchId = $this->branches->resolve($request->integer('branch_id') ?: null, true);
        $template = $this->service->store($branchId, $request->validated(), (int) $request->user()->id);

        return ApiResponse::success(body: $template);
    }

    public function update(SaveIndentTemplateRequest $request, int $id): JsonResponse
    {
        return ApiResponse::success(body: $this->service->update($id, $request->validated()));
    }

    public function destroy(int $id): JsonResponse
    {
        $this->service->destroy($id);

        return ApiResponse::success(body: ['deleted' => true]);
    }
}
