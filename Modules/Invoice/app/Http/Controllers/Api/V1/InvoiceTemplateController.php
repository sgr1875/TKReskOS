<?php

namespace Modules\Invoice\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Core\Http\Controllers\Controller;
use Modules\Invoice\Enums\InvoicePaperSize;
use Modules\Invoice\Http\Requests\Api\V1\SaveInvoiceTemplateRequest;
use Modules\Invoice\Services\InvoicePDF\InvoicePDFServiceInterface;
use Modules\Invoice\Services\InvoiceTemplate\InvoiceTemplateService;
use Modules\Invoice\Support\InvoiceTemplateLayout;
use Modules\Support\ApiResponse;

class InvoiceTemplateController extends Controller
{
    public function __construct(
        protected InvoiceTemplateService $service,
        protected InvoicePDFServiceInterface $pdf,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paper = InvoicePaperSize::tryFrom((string) $request->query('paper_size'));

        return ApiResponse::success(body: $this->service->list($paper)->map(fn ($template) => $this->present($template)));
    }

    public function show(int $id): JsonResponse
    {
        return ApiResponse::success(body: $this->present($this->service->find($id)));
    }

    public function store(SaveInvoiceTemplateRequest $request): JsonResponse
    {
        $template = $this->service->store(
            $request->string('name')->toString(),
            InvoicePaperSize::from($request->string('paper_size')->toString()),
            $request->input('layout'),
        );

        return ApiResponse::created(body: $this->present($template));
    }

    public function update(SaveInvoiceTemplateRequest $request, int $id): JsonResponse
    {
        $template = $this->service->update(
            $id,
            $request->string('name')->toString(),
            (array) $request->input('layout', []),
        );

        return ApiResponse::updated(body: $this->present($template));
    }

    public function duplicate(int $id): JsonResponse
    {
        return ApiResponse::created(body: $this->present($this->service->duplicate($id)));
    }

    public function setDefault(int $id): JsonResponse
    {
        return ApiResponse::updated(body: $this->present($this->service->setDefault($id)));
    }

    public function destroy(int $id): JsonResponse
    {
        $this->service->destroy($id);

        return ApiResponse::destroyed(true);
    }

    /**
     * Preview the template on the most recent invoice, as an inline PDF.
     */
    public function preview(int $id): Response|JsonResponse
    {
        $template = $this->service->find($id);
        $response = $this->pdf->previewTemplate($template);

        return $response ?? ApiResponse::errors(
            ['invoice' => [__('invoice::invoices.templates.no_invoice')]],
            __('invoice::invoices.templates.no_invoice'),
            404,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function present(\Modules\Invoice\Models\InvoiceTemplate $template): array
    {
        $paper = $this->service->paperOf($template);

        return [
            'id' => $template->id,
            'name' => $template->name,
            'paper_size' => $paper->value,
            'is_thermal' => $paper->isThermal(),
            'is_default' => (bool) $template->is_default,
            'layout' => InvoiceTemplateLayout::forPaper($paper, $template->layout ?? []),
            'default_layout' => InvoiceTemplateLayout::defaultFor($paper),
            'block_keys' => InvoiceTemplateLayout::keysFor($paper),
            'updated_at' => optional($template->updated_at)->format('Y-m-d H:i:s'),
        ];
    }
}
