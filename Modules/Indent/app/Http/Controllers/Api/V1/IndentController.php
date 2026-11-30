<?php

namespace Modules\Indent\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Branch\Services\BranchAccess\BranchAccessService;
use Modules\Core\Http\Controllers\Controller;
use Modules\Indent\Enums\IndentPriority;
use Modules\Indent\Http\Requests\Api\V1\DecideIndentRequest;
use Modules\Indent\Http\Requests\Api\V1\SaveIndentRequest;
use Modules\Indent\Models\IndentCostCentre;
use Modules\Indent\Models\IndentDepartment;
use Modules\Indent\Models\StockLocation;
use Modules\Indent\Services\Indent\IndentServiceInterface;
use Modules\Indent\Transformers\Api\V1\IndentResource;
use Modules\Inventory\Models\Ingredient;
use Modules\Support\ApiResponse;

class IndentController extends Controller
{
    public function __construct(
        protected IndentServiceInterface $service,
        protected BranchAccessService $branches,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::pagination(
            paginator: $this->service->paginate(
                filters: $request->input('filters', []),
                perPage: min((int) $request->input('per_page', 100), 100),
            ),
            resource: IndentResource::class,
        );
    }

    /** Daily consolidated indent value for a date range and departments. */
    public function report(Request $request): JsonResponse
    {
        $d = $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
            'department_ids' => 'nullable|array',
            'department_ids.*' => 'integer',
            'branch_id' => 'nullable|integer',
        ]);

        $branchId = $this->branches->resolve($request->integer('branch_id') ?: null, false);
        if ($branchId === null) {
            return ApiResponse::success(body: ['days' => [], 'totals' => app(\Modules\Indent\Services\Indent\IndentReportService::class)->emptyTotals()]);
        }

        return ApiResponse::success(body: app(\Modules\Indent\Services\Indent\IndentReportService::class)->daily(
            $branchId,
            $d['from'] ?? null,
            $d['to'] ?? null,
            array_map('intval', $d['department_ids'] ?? []),
        ));
    }

    /** Indents issued on one date, for the report's inline view. */
    public function reportDay(Request $request): JsonResponse
    {
        $d = $request->validate([
            'date' => 'required|date',
            'department_ids' => 'nullable|array',
            'department_ids.*' => 'integer',
            'branch_id' => 'nullable|integer',
        ]);

        $branchId = $this->branches->resolve($request->integer('branch_id') ?: null, false);
        if ($branchId === null) {
            return ApiResponse::success(body: []);
        }

        return ApiResponse::success(body: app(\Modules\Indent\Services\Indent\IndentReportService::class)->issuedOn(
            $branchId,
            $d['date'],
            array_map('intval', $d['department_ids'] ?? []),
        ));
    }

    /** Excel download of every item of the indents issued on one date. */
    public function reportDayExport(Request $request)
    {
        $d = $request->validate([
            'date' => 'required|date',
            'department_ids' => 'nullable|array',
            'department_ids.*' => 'integer',
            'branch_id' => 'nullable|integer',
        ]);

        $branchId = $this->branches->resolve($request->integer('branch_id') ?: null, false);
        $rows = $branchId === null ? [] : app(\Modules\Indent\Services\Indent\IndentReportService::class)->issuedLinesOn(
            $branchId,
            $d['date'],
            array_map('intval', $d['department_ids'] ?? []),
        );

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \Modules\Indent\Exports\IssuedIndentsExport($rows, $d['date']),
            'issued-indents-'.$d['date'].'.xlsx',
        );
    }

    public function show(int $id): JsonResponse
    {
        return ApiResponse::success(
            body: new IndentResource($this->service->find($id))
        );
    }

    /**
     * Reference lists for the indent form, limited to the branch the user can act in.
     */
    public function meta(Request $request): JsonResponse
    {
        $branchId = $this->branches->resolve($request->integer('branch_id') ?: null, false);
        $branches = \Modules\Branch\Models\Branch::query()->orderBy('name')->get(['id', 'name']);
        $unitModels = \Modules\Inventory\Models\Unit::query()->orderBy('name')->get(['id', 'name', 'symbol', 'type']);
        $units = $unitModels->map(fn ($unit) => ['id' => $unit->id, 'label' => (string) ($unit->symbol ?: $unit->name)])->values();

        // Without a branch, lists stay empty so no other branch's data is returned.
        if ($branchId === null) {
            return ApiResponse::success(body: [
                'branch_id' => null,
                'requires_branch' => true,
                'branches' => $branches,
                'units' => $units,
                'departments' => [],
                'cost_centres' => [],
                'stores' => [],
                'ingredients' => [],
                'priorities' => IndentPriority::cases(),
            ]);
        }

        return ApiResponse::success(body: [
            'branch_id' => $branchId,
            'requires_branch' => false,
            'branches' => $branches,
            'units' => $units,
            'departments' => IndentDepartment::query()->where('branch_id', $branchId)->where('is_active', true)
                ->orderBy('name')->get(['id', 'name', 'code']),
            'cost_centres' => IndentCostCentre::query()->where('branch_id', $branchId)->where('is_active', true)
                ->orderBy('name')->get(['id', 'name', 'code', 'department_id']),
            'stores' => StockLocation::query()->where('branch_id', $branchId)->where('type', 'store')
                ->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'ingredients' => Ingredient::query()
                ->with('unit:id,name,symbol,type')
                ->where(fn ($query) => $query->where('branch_id', $branchId)->orWhereNull('branch_id'))
                ->orderBy('name')->get(['id', 'name', 'unit_id'])
                ->map(fn ($ingredient) => [
                    'id' => $ingredient->id,
                    'name' => $ingredient->name,
                    'unit_id' => $ingredient->unit_id,
                    'unit' => (string) ($ingredient->unit?->symbol ?? $ingredient->unit?->name ?? ''),
                    // UOMs this item can be requested in: its stock unit and the units that convert to it.
                    'unit_ids' => $ingredient->unit ? \Modules\Indent\Support\UnitConversion::allowedFor($ingredient->unit, $unitModels) : [],
                ])->values(),
            'priorities' => IndentPriority::cases(),
        ]);
    }

    public function store(SaveIndentRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['branch_id'] = $this->branches->resolve($data['branch_id'] ?? null, true);

        return ApiResponse::created(
            body: new IndentResource($this->service->create($data, $request->user())),
            resource: 'indent::indents.indent',
        );
    }

    public function update(SaveIndentRequest $request, int $id): JsonResponse
    {
        return ApiResponse::updated(
            body: new IndentResource($this->service->update($id, $request->validated(), $request->user())),
            resource: 'indent::indents.indent',
        );
    }

    public function submit(Request $request, int $id): JsonResponse
    {
        return ApiResponse::success(
            body: new IndentResource($this->service->submit($id, $request->user())),
        );
    }

    public function withdraw(Request $request, int $id): JsonResponse
    {
        return ApiResponse::success(
            body: new IndentResource($this->service->withdraw($id, $request->user())),
        );
    }

    public function decide(DecideIndentRequest $request, int $id): JsonResponse
    {
        return ApiResponse::success(
            body: new IndentResource($this->service->decide($id, $request->validated(), $request->user())),
        );
    }
}
