<?php

namespace Modules\SalesInsights\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\SalesInsights\Http\Requests\Api\V1\SalesInsightsRequest;
use Modules\SalesInsights\Services\SalesInsightsService;
use Modules\Support\ApiResponse;
use RuntimeException;

class SalesInsightsController extends Controller
{
    public function __construct(private readonly SalesInsightsService $insights) {}

    public function overview(SalesInsightsRequest $request): JsonResponse
    {
        return $this->run(function (int $branchId) use ($request) {
            [$from, $to] = $this->insights->resolveRange($request->validated('date_from'), $request->validated('date_to'));

            return $this->insights->overview($branchId, $from, $to);
        }, $request);
    }

    public function products(SalesInsightsRequest $request): JsonResponse
    {
        return $this->run(function (int $branchId) use ($request) {
            [$from, $to] = $this->insights->resolveRange($request->validated('date_from'), $request->validated('date_to'));

            return $this->insights->products(
                $branchId,
                $from,
                $to,
                $request->validated('sort', 'quantity'),
                (int) $request->validated('limit', 10),
                $request->validated('q'),
            );
        }, $request);
    }

    public function stock(SalesInsightsRequest $request): JsonResponse
    {
        return $this->run(fn (int $branchId) => $this->insights->stock($branchId), $request);
    }

    /**
     * Resolve the branch (the request's, or the default) and run a report, returning 422 for range
     * or configuration problems instead of a server error.
     */
    private function run(\Closure $report, SalesInsightsRequest $request): JsonResponse
    {
        try {
            $branchId = (int) ($request->validated('branch_id') ?? $this->insights->defaultBranchId());

            if ($branchId === 0) {
                return ApiResponse::errors(['branch' => ['No active branch found.']], null, 422);
            }

            return ApiResponse::success($report($branchId));
        } catch (RuntimeException $exception) {
            return ApiResponse::errors(['report' => [$exception->getMessage()]], null, 422);
        }
    }
}
