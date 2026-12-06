<?php

namespace Modules\Hrms\Http\Controllers\Api\V1;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Hrms\Services\BranchScope;
use Illuminate\Support\Facades\DB;
use Modules\Hrms\Services\HrmsService;
use Modules\Hrms\Services\WorkforceInsightsService;
use Modules\Support\ApiResponse;

/** Employees, shifts, roster, attendance and leave. Business rules are in HrmsService. */
class WorkforceController extends Controller
{
    public function __construct(private HrmsService $hr) {}

    public function dashboard(): JsonResponse
    {
        return ApiResponse::success($this->hr->dashboard($this->company()));
    }

    /** Attendance and leave insights for the dashboard. Defaults: date today, trend over the last seven days. */
    public function insights(Request $request, WorkforceInsightsService $insights): JsonResponse
    {
        $d = $request->validate([
            'date' => 'nullable|date',
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
        ]);
        $date = $d['date'] ?? now()->toDateString();
        $to = $d['to'] ?? $date;
        $from = $d['from'] ?? \Carbon\CarbonImmutable::parse($to)->subDays(6)->toDateString();

        return ApiResponse::success($insights->insights($this->company(), $date, $from, $to));
    }

    public function employees(): JsonResponse
    {
        return ApiResponse::success($this->hr->employees($this->company()));
    }

    public function saveEmployee(Request $request, ?int $id = null): JsonResponse
    {
        $d = $request->validate([
            'employee_code' => 'required|string|max:30', 'name' => 'required|string|max:120',
            'phone' => 'nullable|string|max:30', 'email' => 'nullable|email|max:120',
            'department_id' => 'nullable|integer', 'designation_id' => 'nullable|integer', 'manager_id' => 'nullable|integer',
            'joined_on' => 'required|date', 'termination_date' => 'nullable|date', 'date_of_birth' => 'nullable|date',
            'termination_reason' => 'nullable|string|max:2000',
            'status' => 'nullable|in:active,on_leave,resigned,terminated',
            'gender' => 'nullable|in:male,female,other', 'marital_status' => 'nullable|in:single,married,other',
            'emergency_contact' => 'required|string|max:30', 'present_address' => 'nullable|string|max:1000',
            'permanent_address' => 'nullable|string|max:1000', 'notes' => 'nullable|string|max:2000',
            'id_number' => 'nullable|string|max:60', 'bank_name' => 'nullable|string|max:120',
            'bank_branch' => 'nullable|string|max:120', 'bank_account_name' => 'nullable|string|max:120',
            'bank_ifsc' => 'nullable|string|size:11', 'bank_swift' => 'nullable|string|max:11',
        ]);
        $d['phone'] = $this->normalizePhone($d['phone'] ?? null);
        $d['emergency_contact'] = $this->normalizePhone($d['emergency_contact']);
        // Sensitive fields are dropped for users without payroll access: their form does not send them,
        // and a request that does send them cannot change them.
        if (! $this->canSeeSensitive($request)) {
            foreach (HrmsService::SENSITIVE_FIELDS as $f) {
                unset($d[$f]);
            }
        }

        return $this->run(fn () => ApiResponse::success(['id' => $this->hr->saveEmployee($this->company(), $d, $id)], $id ? 200 : 201));
    }

    /** Lookups for the employee form, plus whether this user may see and edit sensitive fields. */
    public function employeeFormMeta(Request $request): JsonResponse
    {
        $c = $this->company();
        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;
        $departmentId = $request->query('department_id') ? (int) $request->query('department_id') : null;

        return ApiResponse::success([
            'can_see_sensitive' => $this->canSeeSensitive($request),
            'branches' => $this->hr->branches(),
            'departments' => DB::table('indent_departments')->where('company_id', $c)->whereNull('deleted_at')
                ->where('is_active', true)
                ->when($branchId, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $branchId)))
                ->orderBy('name')->get(['id', 'name', 'branch_id']),
            'designations' => DB::table('hr_designations')->where('company_id', $c)
                ->when($branchId, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $branchId)))
                ->when($departmentId, fn ($q) => $q->where(fn ($w) => $w->whereNull('department_id')->orWhere('department_id', $departmentId)))
                ->orderBy('name')->get(['id', 'name', 'branch_id', 'department_id']),
            'managers' => BranchScope::employeeQuery($c)->orderBy('name')->get(['id', 'name', 'employee_code']),
            'shifts' => DB::table('hr_shift_templates')->where('company_id', $c)->where('is_active', true)->orderBy('name')
                ->get(['id', 'name', 'start_time', 'end_time']),
        ]);
    }

    public function employeeProfile(Request $request, int $id): JsonResponse
    {
        $profile = $this->hr->employeeProfile($this->company(), $id, $this->canSeeSensitive($request));

        return $profile ? ApiResponse::success($profile) : response()->json(['message' => 'Employee not found.'], 404);
    }

    public function employeeShifts(int $id): JsonResponse
    {
        return ApiResponse::success($this->hr->employeeShifts($this->company(), $id));
    }

    /**
     * Store Indian mobile numbers as +91 followed by 10 digits. Accepts 10 digits, or the same with 91 or +91.
     */
    private function normalizePhone(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) !== 10) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'phone' => 'Enter a 10-digit mobile number.',
            ]);
        }

        return '+91'.$digits;
    }

    /**
     * Look up an IFSC code from the public IFSC directory. Returns the bank branch details used to fill the form.
     */
    public function ifscLookup(string $code): JsonResponse
    {
        $code = strtoupper(trim($code));
        if (! preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $code)) {
            return ApiResponse::errors(['ifsc' => ['Enter a valid 11-character IFSC code.']], null, 422);
        }

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(8)->acceptJson()
                ->withOptions(['verify' => storage_path('app/certs/cacert.pem')])
                ->get("https://ifsc.razorpay.com/{$code}");
        } catch (\Throwable) {
            return ApiResponse::errors(['ifsc' => ['IFSC lookup is unavailable right now. You can enter the bank details manually.']], null, 503);
        }
        if (! $response->successful()) {
            return ApiResponse::errors(['ifsc' => ['IFSC code not found.']], null, 404);
        }

        $b = $response->json();

        return ApiResponse::success([
            'ifsc' => $b['IFSC'] ?? $code,
            'bank_name' => $b['BANK'] ?? null,
            'bank_branch' => $b['BRANCH'] ?? null,
            'bank_address' => $b['ADDRESS'] ?? null,
            'bank_city' => $b['CITY'] ?? null,
            'bank_state' => $b['STATE'] ?? null,
        ]);
    }

    public function saveEmployeeShifts(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'rows' => 'present|array|max:50',
            'rows.*.shift_template_id' => 'required|integer',
            'rows.*.effective_from' => 'required|date',
            'rows.*.effective_to' => 'nullable|date',
            'rows.*.working_days' => 'required|array|min:1',
            'rows.*.working_days.*' => 'integer|between:1,7',
        ]);

        return $this->run(function () use ($d, $id) {
            $this->hr->saveEmployeeShifts($this->company(), $id, $d['rows']);

            return ApiResponse::success(['saved' => true]);
        });
    }

    public function leaveReport(Request $request): JsonResponse
    {
        $d = $request->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);

        return ApiResponse::success($this->hr->leaveReport($this->company(), $d['from'], $d['to']));
    }

    public function attendanceReport(Request $request): JsonResponse
    {
        $d = $request->validate(['month' => 'required|date_format:Y-m']);

        return ApiResponse::success($this->hr->attendanceReport($this->company(), $d['month']));
    }

    private function canSeeSensitive(Request $request): bool
    {
        return (bool) $request->user()?->can('admin.hrms_payroll.show');
    }

    public function shiftTemplates(): JsonResponse
    {
        return ApiResponse::success($this->hr->shiftTemplates($this->company()));
    }

    public function saveShiftTemplate(Request $request, ?int $id = null): JsonResponse
    {
        $d = $request->validate([
            'name' => 'required|string|max:60', 'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i', 'break_minutes' => 'nullable|integer|min:0|max:240',
            'is_active' => 'nullable|boolean', 'branch_id' => 'nullable|integer|exists:branches,id',
            'description' => 'nullable|string|max:500',
        ]);

        return $this->run(fn () => ApiResponse::success(['id' => $this->hr->saveShiftTemplate($this->company(), $d, $id)], $id ? 200 : 201));
    }

    public function assignShift(Request $request): JsonResponse
    {
        $d = $request->validate([
            'employee_id' => 'required|integer', 'shift_template_id' => 'nullable|integer',
            'from' => 'required|date', 'to' => 'required|date',
        ]);

        return $this->run(fn () => ApiResponse::success(['days' => $this->hr->assignShift(
            $this->company(), $d['employee_id'], $d['shift_template_id'] ?? null, $d['from'], $d['to'])]));
    }

    public function roster(Request $request): JsonResponse
    {
        $d = $request->validate(['from' => 'required|date', 'to' => 'required|date']);

        return ApiResponse::success($this->hr->roster($this->company(), $d['from'], $d['to']));
    }

    public function clock(Request $request): JsonResponse
    {
        $d = $request->validate([
            'employee_id' => 'required|integer', 'direction' => 'required|in:in,out',
            'latitude' => 'nullable|numeric|between:-90,90', 'longitude' => 'nullable|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0|max:100000',
        ]);

        return $this->run(fn () => ApiResponse::success($this->hr->clock(
            $this->company(), $d['employee_id'], $d['direction'], null,
            isset($d['latitude']) ? (float) $d['latitude'] : null, isset($d['longitude']) ? (float) $d['longitude'] : null,
            isset($d['accuracy']) ? (int) round($d['accuracy']) : null)));
    }

    public function recordAttendance(Request $request): JsonResponse
    {
        $d = $request->validate([
            'employee_id' => 'required|integer', 'work_date' => 'required|date',
            'clock_in' => 'nullable|date_format:Y-m-d H:i', 'clock_out' => 'nullable|date_format:Y-m-d H:i',
            'note' => 'nullable|string|max:255',
        ]);

        return $this->run(function () use ($d) {
            $this->hr->recordAttendance($this->company(), $d['employee_id'], $d['work_date'],
                isset($d['clock_in']) ? $d['clock_in'].':00' : null, isset($d['clock_out']) ? $d['clock_out'].':00' : null, $d['note'] ?? null);

            return ApiResponse::success(['saved' => true]);
        });
    }

    public function leaveTypes(): JsonResponse
    {
        return ApiResponse::success(\Illuminate\Support\Facades\DB::table('hr_leave_types')->where('company_id', $this->company())->orderBy('name')->get());
    }

    public function saveLeaveType(Request $request, ?int $id = null): JsonResponse
    {
        $d = $request->validate([
            'name' => 'required|string|max:60', 'is_paid' => 'nullable|boolean',
            'annual_quota_days' => 'nullable|numeric|min:0|max:366', 'is_active' => 'nullable|boolean',
        ]);

        return $this->run(fn () => ApiResponse::success(['id' => $this->hr->saveLeaveType($this->company(), $d, $id)], $id ? 200 : 201));
    }

    public function leaveBalances(Request $request): JsonResponse
    {
        $d = $request->validate(['year' => 'nullable|integer|between:2000,2100']);

        return ApiResponse::success($this->hr->leaveBalances($this->company(), (int) ($d['year'] ?? now()->year)));
    }

    public function leaveRequests(): JsonResponse
    {
        $rows = \Illuminate\Support\Facades\DB::table('hr_leave_requests as l')
            ->join('hr_employees as e', 'e.id', '=', 'l.employee_id')->join('hr_leave_types as t', 't.id', '=', 'l.leave_type_id')
            ->where('l.company_id', $this->company())->whereIn('l.employee_id', BranchScope::employeeIds($this->company()))->orderByDesc('l.id')
            ->get(['l.*', 'e.name as employee', 't.name as leave_type']);

        return ApiResponse::success($rows);
    }

    public function requestLeave(Request $request): JsonResponse
    {
        $d = $request->validate([
            'employee_id' => 'required|integer', 'leave_type_id' => 'required|integer',
            'start_date' => 'required|date', 'end_date' => 'required|date', 'reason' => 'nullable|string|max:255',
        ]);

        return $this->run(fn () => ApiResponse::success(['id' => $this->hr->requestLeave(
            $this->company(), $d['employee_id'], $d['leave_type_id'], $d['start_date'], $d['end_date'], $d['reason'] ?? null)], 201));
    }

    public function decideLeave(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['decision' => 'required|in:approve,reject']);

        return $this->run(function () use ($d, $id) {
            $this->hr->decideLeave($this->company(), $id, $d['decision'] === 'approve', (int) auth()->id());

            return ApiResponse::success(['decided' => true]);
        });
    }

    public function cancelLeave(int $id): JsonResponse
    {
        return $this->run(function () use ($id) {
            $this->hr->cancelLeave($this->company(), $id);

            return ApiResponse::success(['cancelled' => true]);
        });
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
