<?php

namespace Modules\Hrms\Http\Controllers\Api\V1;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Hrms\Services\BranchScope;
use Illuminate\Support\Facades\DB;
use Modules\Hrms\Services\HrmsService;
use Modules\Support\ApiResponse;

/** Salary, advances and payroll runs. Every method here is gated by the hrms_payroll permission. */
class PayrollController extends Controller
{
    public function __construct(private HrmsService $hr) {}

    public function salaries(int $employeeId): JsonResponse
    {
        return ApiResponse::success($this->hr->salaryHistory(1, $employeeId));
    }

    public function addSalary(Request $request, int $employeeId): JsonResponse
    {
        $d = $request->validate([
            'effective_from' => 'required|date', 'monthly_salary' => 'required|numeric|min:0.01|max:99999999',
            'overtime_hourly_rate' => 'nullable|numeric|min:0|max:99999',
        ]);

        return $this->run(function () use ($d, $employeeId) {
            $this->hr->addSalary(1, $employeeId, $d['effective_from'], (float) $d['monthly_salary'], (float) ($d['overtime_hourly_rate'] ?? 0));

            return ApiResponse::success(['saved' => true], 201);
        });
    }

    public function advances(): JsonResponse
    {
        BranchScope::denyRestricted('Payroll');
        return ApiResponse::success(DB::table('hr_advances as a')->join('hr_employees as e', 'e.id', '=', 'a.employee_id')
            ->where('a.company_id', 1)->orderByDesc('a.id')->get(['a.*', 'e.name as employee']));
    }

    public function giveAdvance(Request $request): JsonResponse
    {
        $d = $request->validate([
            'employee_id' => 'required|integer', 'amount' => 'required|numeric|min:0.01',
            'monthly_deduction' => 'required|numeric|min:0.01', 'given_on' => 'required|date',
        ]);

        return $this->run(fn () => ApiResponse::success(['id' => $this->hr->giveAdvance(1, $d['employee_id'],
            (float) $d['amount'], (float) $d['monthly_deduction'], $d['given_on'])], 201));
    }

    public function runs(): JsonResponse
    {
        return ApiResponse::success($this->hr->runs(1));
    }

    public function calculate(Request $request): JsonResponse
    {
        $d = $request->validate(['month' => 'required|date_format:Y-m']);

        return $this->run(fn () => ApiResponse::success(['run_id' => $this->hr->calculateRun(1, $d['month'])]));
    }

    public function payslips(int $runId): JsonResponse
    {
        return ApiResponse::success($this->hr->payslips(1, $runId));
    }

    /** Download one payslip as PDF. Uses the stored payroll figures. */
    public function payslipPdf(int $id): \Symfony\Component\HttpFoundation\Response
    {
        try {
            $data = $this->hr->payslipForPdf(1, $id);
        } catch (DomainException $e) {
            return ApiResponse::errors(['payslip' => [$e->getMessage()]], $e->getMessage(), 404);
        }
        $html = view('hrms::payroll.payslip', $data)->render();

        $dompdf = new \Dompdf\Dompdf(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $name = 'payslip-'.$data['employee_code'].'-'.$data['period_month'].'.pdf';

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    public function finalize(int $runId): JsonResponse
    {
        return $this->run(function () use ($runId) {
            $this->hr->finalizeRun(1, $runId, (int) auth()->id());

            return ApiResponse::success(['finalized' => true]);
        });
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
