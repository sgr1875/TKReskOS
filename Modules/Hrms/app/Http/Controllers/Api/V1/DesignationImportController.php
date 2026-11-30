<?php

namespace Modules\Hrms\Http\Controllers\Api\V1;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Core\Http\Controllers\Controller;
use Modules\Hrms\Services\BranchScope;
use Modules\Hrms\Services\DesignationImportService;
use Modules\Support\ApiResponse;

class DesignationImportController extends Controller
{
    public function __construct(private DesignationImportService $imports) {}

    public function template(): Response
    {
        $this->authorizeCompanyWide();

        return response($this->imports->template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="designations-template.csv"',
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $this->authorizeCompanyWide();

        return $this->run(fn () => $this->imports->preview($this->validatedFile($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeCompanyWide();

        return $this->run(fn () => $this->imports->save($this->validatedFile($request)), 'Designations imported.');
    }

    private function run(callable $action, ?string $message = null): JsonResponse
    {
        try {
            return ApiResponse::success($action(), message: $message);
        } catch (DomainException $e) {
            return ApiResponse::errors(['file' => [$e->getMessage()]], $e->getMessage(), 422);
        }
    }

    private function validatedFile(Request $request)
    {
        $request->validate(['file' => 'required|file|max:5120|mimes:csv,txt,xls,xlsx']);

        return $request->file('file');
    }

    /** Designations are company-wide, so branch-restricted HR users cannot import them. */
    private function authorizeCompanyWide(): void
    {
        abort_if(BranchScope::restricted(), 403, 'Only company-wide HR users can import designations.');
    }
}
