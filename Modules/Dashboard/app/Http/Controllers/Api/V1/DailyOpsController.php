<?php

namespace Modules\Dashboard\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Branch\Services\BranchAccess\BranchAccessServiceInterface;
use Modules\Core\Http\Controllers\Controller;
use Modules\Dashboard\Services\DailyOps\DailyOpsSummary;
use Modules\Support\ApiResponse;

class DailyOpsController extends Controller
{
    public function __construct(
        private DailyOpsSummary $summary,
        private BranchAccessServiceInterface $branchAccess,
    ) {}

    /**
     * Outlets the signed-in user may view. Branch-assigned users get only their own outlet.
     */
    public function branches(): JsonResponse
    {
        $assigned = $this->branchAccess->assignedBranchId();

        $rows = DB::table('branches')
            ->whereNull('deleted_at')
            ->where('is_active', 1)
            ->when($assigned !== null, fn ($q) => $q->where('id', $assigned))
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->get(['id', 'name', 'is_main']);

        return ApiResponse::success($rows->map(function ($r) {
            $name = json_decode((string) $r->name, true);

            return [
                'id' => (int) $r->id,
                'name' => is_array($name) ? (string) ($name['en'] ?? reset($name)) : (string) $r->name,
                'is_main' => (bool) $r->is_main,
            ];
        })->values()->all());
    }

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        // Enforces branch assignment: an assigned user can only request their own outlet.
        $branchId = $this->branchAccess->resolve(isset($data['branch_id']) ? (int) $data['branch_id'] : null)
            ?? (int) DB::table('branches')->whereNull('deleted_at')->where('is_active', 1)
                ->orderByDesc('is_main')->orderBy('id')->value('id');

        $today = now('Asia/Kolkata')->toDateString();
        $from = $data['from'] ?? $data['date'] ?? $today;
        $to = $data['to'] ?? $data['date'] ?? $from;

        // Keep a single request bounded so the product and day breakdowns stay small.
        abort_if(strtotime($to) - strtotime($from) > 92 * 86400, 422, 'Date range cannot exceed 93 days.');

        return ApiResponse::success($this->summary->summary($branchId, $from, $to));
    }
}
