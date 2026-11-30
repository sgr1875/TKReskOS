<?php

namespace Modules\Hrms\Http\Controllers\Api\V1;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\Hrms\Services\BranchScope;
use Illuminate\Support\Facades\DB;
use Modules\Support\ApiResponse;

/** Simple HR masters: departments, designations, document types and holidays. */
class MasterController extends Controller
{
    /** Resource key => table, whether it has a flag column, and the column that must be unique. */
    private const RESOURCES = [
        'departments' => ['table' => 'hr_departments', 'unique' => 'name'],
        'designations' => ['table' => 'hr_designations', 'unique' => 'name'],
        'document-types' => ['table' => 'hr_document_types', 'unique' => 'name'],
        'holidays' => ['table' => 'hr_holidays', 'unique' => 'holiday_date'],
    ];

    public function index(string $resource): JsonResponse
    {
        $order = $resource === 'holidays' ? 'holiday_date' : 'name';

        if ($resource === 'departments') {
            // Departments are the Indent department master; HRMS reads them, it does not keep its own list.
            $query = DB::table('indent_departments')->where('company_id', 1)->whereNull('deleted_at')
                ->where('is_active', true)->orderBy('name');
            if (BranchScope::restricted()) {
                $query->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', BranchScope::branchIds()));
            }

            return ApiResponse::success($query->get(['id', 'name', 'branch_id']));
        }

        $query = DB::table($this->table($resource))->where('company_id', 1)->orderBy($order);
        if (in_array($resource, ['designations'], true) && BranchScope::restricted()) {
            $query->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', BranchScope::branchIds()));
        }

        return ApiResponse::success($query->get());
    }

    public function store(Request $request, string $resource): JsonResponse
    {
        $this->rejectDepartmentWrite($resource);
        $data = $this->validated($request, $resource);
        try {
            $id = DB::table($this->table($resource))->insertGetId($data + ['company_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return response()->json(['message' => 'That value already exists.'], 422);
        }

        return ApiResponse::success(['id' => $id], 201);
    }

    public function update(Request $request, string $resource, int $id): JsonResponse
    {
        $this->rejectDepartmentWrite($resource);
        $data = $this->validated($request, $resource);
        try {
            $n = DB::table($this->table($resource))->where('company_id', 1)->where('id', $id)->update($data + ['updated_at' => now()]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return response()->json(['message' => 'That value already exists.'], 422);
        }
        if ($n === 0 && ! DB::table($this->table($resource))->where('id', $id)->exists()) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        return ApiResponse::success(['saved' => true]);
    }

    public function destroy(string $resource, int $id): JsonResponse
    {
        $this->rejectDepartmentWrite($resource);
        DB::table($this->table($resource))->where('company_id', 1)->where('id', $id)->delete();

        return ApiResponse::success(['deleted' => true]);
    }

    private function validated(Request $request, string $resource): array
    {
        $this->table($resource);
        if ($resource === 'holidays') {
            $d = $request->validate(['holiday_date' => 'required|date', 'name' => 'required|string|max:120']);

            return ['holiday_date' => $d['holiday_date'], 'name' => trim($d['name'])];
        }
        $d = $request->validate([
            'name' => 'required|string|max:120', 'is_required' => 'nullable|boolean',
            'branch_id' => 'nullable|integer', 'department_id' => 'nullable|integer',
            'description' => 'nullable|string|max:500', 'salary_grade' => 'nullable|string|max:40',
            'is_active' => 'nullable|boolean',
        ]);
        $row = ['name' => trim($d['name'])];
        if ($resource === 'document-types') {
            $row['is_required'] = (bool) ($d['is_required'] ?? false);
        }
        if (in_array($resource, ['departments', 'designations'], true)) {
            $row['branch_id'] = $d['branch_id'] ?? null;
            if ($row['branch_id'] !== null && ! DB::table('branches')->where('id', $row['branch_id'])->exists()) {
                throw ValidationException::withMessages(['branch_id' => ['Branch not found.']]);
            }
            if (! BranchScope::allowsBranch($row['branch_id'])) {
                throw ValidationException::withMessages(['branch_id' => ['Choose one of your branches.']]);
            }
        }
        if ($resource === 'designations') {
            $row['department_id'] = $d['department_id'] ?? null;
            if ($row['department_id'] !== null && ! DB::table('indent_departments')->where('id', $row['department_id'])->whereNull('deleted_at')->exists()) {
                throw ValidationException::withMessages(['department_id' => ['Department not found.']]);
            }
            $row['description'] = isset($d['description']) ? trim($d['description']) ?: null : null;
            $row['salary_grade'] = isset($d['salary_grade']) ? trim($d['salary_grade']) ?: null : null;
            $row['is_active'] = (bool) ($d['is_active'] ?? true);
        }

        return $row;
    }

    private function table(string $resource): string
    {
        if (! isset(self::RESOURCES[$resource])) {
            throw new DomainException('Unknown HR master.');
        }

        return self::RESOURCES[$resource]['table'];
    }

    /** Departments are maintained in Indent Masters; HRMS only reads them. */
    private function rejectDepartmentWrite(string $resource): void
    {
        if ($resource === 'departments') {
            throw ValidationException::withMessages(['name' => ['Departments are managed in Indent Masters.']]);
        }
    }
}
