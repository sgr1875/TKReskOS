<?php

namespace Modules\Hrms\Http\Controllers\Api\V1;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Hrms\Services\BranchScope;
use Modules\Hrms\Services\HrmsService;
use Modules\Support\ApiResponse;

/** Attendance events, overtime requests, geofences, late policy and the audit log. Rules are in HrmsService. */
class AttendanceController extends Controller
{
    public function __construct(private HrmsService $hr) {}

    public function events(Request $request): JsonResponse
    {
        $d = $request->validate([
            'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'employee_id' => 'nullable|integer',
        ]);
        $today = now()->toDateString();

        return ApiResponse::success($this->hr->events($this->company(), $d['from'] ?? $today, $d['to'] ?? $today, $d['employee_id'] ?? null));
    }

    public function overtimeRequests(Request $request): JsonResponse
    {
        $d = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']);
        $from = $d['from'] ?? now()->startOfMonth()->toDateString();
        $to = $d['to'] ?? now()->endOfMonth()->toDateString();

        return ApiResponse::success($this->hr->overtimeRequests($this->company(), $from, $to));
    }

    public function requestOvertime(Request $request): JsonResponse
    {
        $d = $request->validate([
            'employee_id' => 'required|integer', 'work_date' => 'required|date',
            'minutes' => 'required|integer|between:1,1440', 'reason' => 'nullable|string|max:255',
        ]);

        return $this->run(fn () => ApiResponse::success(['id' => $this->hr->requestOvertime(
            $this->company(), $d['employee_id'], $d['work_date'], $d['minutes'], $d['reason'] ?? null)], 201));
    }

    public function decideOvertime(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['decision' => 'required|in:approve,reject']);

        return $this->run(function () use ($id, $d) {
            $this->hr->decideOvertime($this->company(), $id, $d['decision'] === 'approve');

            return ApiResponse::success(['id' => $id]);
        });
    }

    public function attendancePolicy(): JsonResponse
    {
        return ApiResponse::success($this->hr->attendancePolicy($this->company()));
    }

    public function saveAttendancePolicy(Request $request): JsonResponse
    {
        $d = $request->validate(['grace_minutes' => 'required|integer|between:0,240']);
        $this->hr->saveAttendancePolicy($this->company(), $d['grace_minutes']);

        return ApiResponse::success($this->hr->attendancePolicy($this->company()));
    }

    public function geofences(): JsonResponse
    {
        return ApiResponse::success($this->hr->geofences($this->company()));
    }

    public function saveGeofence(Request $request, ?int $id = null): JsonResponse
    {
        $d = $request->validate([
            'name' => 'required|string|max:80', 'branch_id' => 'nullable|integer',
            'scope_type' => 'nullable|in:global,branch', 'priority' => 'nullable|integer|between:1,999',
            'active_days' => 'nullable|array', 'active_days.*' => 'integer|between:1,7',
            'on_violation' => 'nullable|in:reject,flag', 'grace_distance_m' => 'nullable|integer|between:0,500',
            'min_accuracy_m' => 'nullable|integer|between:0,500', 'block_mock_location' => 'nullable|boolean',
            'latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180',
            'radius_m' => 'required|integer|between:10,5000', 'is_active' => 'nullable|boolean',
        ]);

        return $this->run(fn () => ApiResponse::success(['id' => $this->hr->saveGeofence($this->company(), $d, $id)], $id ? 200 : 201));
    }

    public function branches(): JsonResponse
    {
        return ApiResponse::success($this->hr->branches());
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $limit = min(500, max(1, (int) $request->query('limit', 200)));

        return ApiResponse::success($this->hr->auditLogs($this->company(), $limit));
    }

    private function company(): int
    {
        return 1; // single-company tenancy for this install; tenant rows carry company_id
    }

    private function run(callable $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
