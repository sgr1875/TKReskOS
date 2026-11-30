<?php

namespace Modules\Indent\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Branch\Services\BranchAccess\BranchAccessService;
use Modules\Core\Http\Controllers\Controller;
use Modules\Indent\Services\IndentStore\IndentStoreService;
use Modules\Indent\Transformers\Api\V1\IndentResource;
use Modules\Support\ApiResponse;

class IndentStoreController extends Controller
{
    public function __construct(
        protected IndentStoreService $service,
        protected BranchAccessService $branches,
    ) {}

    /**
     * Indents waiting on the store, for the branch.
     */
    public function queue(Request $request): JsonResponse
    {
        $branchId = $this->branches->resolve($request->integer('branch_id') ?: null, false);

        return ApiResponse::success(body: $branchId === null
            ? []
            : IndentResource::collection($this->service->queue($branchId))->resolve($request));
    }

    /**
     * Items the store could not reserve or issue, per ingredient.
     */
    public function shortages(Request $request): JsonResponse
    {
        $branchId = $this->branches->resolve($request->integer('branch_id') ?: null, false);

        return ApiResponse::success(body: $branchId === null ? [] : $this->service->shortages($branchId));
    }

    public function issue(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['lines' => 'required|array|min:1', 'lines.*.item_id' => 'required|integer', 'lines.*.quantity' => 'required|numeric']);

        return ApiResponse::success(body: new IndentResource($this->service->issue($id, $data['lines'], $request->user())));
    }

    public function closeShort(Request $request, int $id): JsonResponse
    {
        return ApiResponse::success(body: new IndentResource($this->service->closeShort($id, $request->user())));
    }

    public function receive(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['lines' => 'required|array|min:1', 'lines.*.item_id' => 'required|integer', 'lines.*.quantity' => 'required|numeric']);

        return ApiResponse::success(body: new IndentResource($this->service->receive($id, $data['lines'], $request->user())));
    }

    public function returnUnused(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['lines' => 'required|array|min:1', 'lines.*.item_id' => 'required|integer', 'lines.*.quantity' => 'required|numeric']);

        return ApiResponse::success(body: new IndentResource($this->service->returnUnused($id, $data['lines'], $request->user())));
    }
}
