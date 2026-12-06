<?php

namespace Modules\Invoice\Services\InvoicePDF;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Modules\Invoice\Enums\InvoicePaperSize;
use Modules\Invoice\Models\Invoice;
use Modules\Invoice\Models\InvoiceTemplate;
use Modules\Invoice\Services\InvoiceTemplate\InvoiceTemplateService;
use Modules\Invoice\Support\GstBreakdown;
use Modules\Invoice\Support\InvoiceTemplateLayout;
use Modules\Pdf\Data\PdfRenderRequest;
use Modules\Pdf\Enums\PdfDocumentType;
use Modules\Pdf\Services\Generator\PdfGeneratorInterface;
use Modules\Printer\Services\Render\ReceiptPaperHeight;
use Modules\Support\Money;
use Modules\Tax\Support\TaxSummary;
use Throwable;

class InvoicePDFService implements InvoicePDFServiceInterface
{
    public function __construct(
        protected PdfGeneratorInterface $pdfGenerator,
        protected InvoiceTemplateService $templates,
    ) {}

    /** {@inheritDoc} */
    public function view(string $uuid): Response
    {
        $invoice = $this->getInvoice($uuid);

        $content = $this->getContent($invoice, $this->templates->defaultTemplate());

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="invoice-'.$invoice->invoice_number.'.pdf"',
        ]);
    }

    /** {@inheritDoc} */
    public function download(string $uuid): Response
    {
        $invoice = $this->getInvoice($uuid);

        $content = $this->getContent($invoice, $this->templates->defaultTemplate());

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="invoice-'.$invoice->invoice_number.'.pdf"',
        ]);
    }

    /**
     * Render the most recent invoice with the given template, for the template editor. Returns null when no invoice exists.
     *
     * @throws Throwable
     */
    public function previewTemplate(InvoiceTemplate $template): ?Response
    {
        $invoice = Invoice::query()
            ->with($this->relations())
            ->latest('issued_at')
            ->first();

        if ($invoice === null) {
            return null;
        }

        return response($this->renderWithTemplate($invoice, $template), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="invoice-template-preview.pdf"',
        ]);
    }

    /**
     * Relations the PDF views read. Loaded on every request so a template render has the same data as the built-in view.
     *
     * @return array<int|string, mixed>
     */
    private function relations(): array
    {
        return [
            'seller',
            'buyer',
            'discounts',
            'taxes',
            'allTaxes',
            'allocations' => fn ($query) => $query->with(['payment']),
            'lines.taxes',
            'branch:id,name',
            'referenceInvoice:id,invoice_number,uuid',
        ];
    }

    /**
     * Get invoice
     */
    private function getInvoice(string $uuid): Invoice
    {
        return Invoice::query()
            ->with($this->relations())
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    /**
     * PDF bytes for one invoice rendered with a template, used by receipt printers that have a template selected.
     *
     * @throws Throwable
     */
    public function renderWithTemplateFor(Invoice $invoice, InvoiceTemplate $template): string
    {
        $invoice->loadMissing($this->relations());

        return $this->renderWithTemplate($invoice, $template);
    }

    /**
     * Get invoice pdf content.
     *
     * A default template is layout only: it is rendered from the stored invoice data on every request and is not cached,
     * so a template edit shows on existing invoices. Without a template the cached built-in PDF is used, as before.
     *
     * @throws Throwable
     */
    private function getContent(Invoice $invoice, ?InvoiceTemplate $template): string
    {
        if ($template !== null) {
            return $this->renderWithTemplate($invoice, $template);
        }

        if (is_null($invoice->file_info)) {
            $content = $this->saveInvoiceFile($invoice);
        } else {
            $content = Storage::disk($invoice->file_info['disk'])->get($invoice->file_info['path']);
        }

        return $content;
    }

    /**
     * Render the invoice with a template's block layout.
     *
     * @throws Throwable
     */
    private function renderWithTemplate(Invoice $invoice, InvoiceTemplate $template): string
    {
        $paper = InvoicePaperSize::tryFrom((string) $template->paper_size) ?? InvoicePaperSize::A4;
        if ($paper->isThermal()) {
            return $this->renderThermal($invoice, $template, $paper);
        }

        return $this->pdfGenerator->generate(new PdfRenderRequest(
            documentType: PdfDocumentType::Invoice,
            view: 'pdf::invoices.custom',
            data: [
                'invoice' => $invoice,
                'taxSummary' => $this->taxSummary($invoice),
                'layout' => InvoiceTemplateLayout::normalize($template->layout ?? []),
            ],
            margins: ['top' => 0, 'right' => 0, 'bottom' => 0, 'left' => 0, 'unit' => 'mm'],
            metadata: [
                'title' => 'Invoice '.$invoice->invoice_number,
                'creator' => 'Forkiva',
            ],
        ));
    }

    /**
     * Render a thermal roll receipt. The roll width is fixed; the length is measured from the content.
     *
     * @throws Throwable
     */
    private function renderThermal(Invoice $invoice, InvoiceTemplate $template, InvoicePaperSize $paper): string
    {
        $width = $paper->widthMm();
        $view = view('pdf::invoices.thermal', [
            'invoice' => $invoice,
            'taxSummary' => $this->taxSummary($invoice),
            'layout' => InvoiceTemplateLayout::forPaper($paper, $template->layout ?? []),
            'paperWidthMm' => $width,
            // Same roll profile the POS and kiosk receipts use, so the invoice prints with their layout.
            'profile' => config('printer.media_profiles.'.$paper->value, ['paper_width_mm' => $width]),
        ]);

        return $this->pdfGenerator->generate(new PdfRenderRequest(
            documentType: PdfDocumentType::Invoice,
            view: $view->name(),
            data: $view->getData(),
            format: null,
            paperSize: [
                'width' => $width,
                'height' => app(ReceiptPaperHeight::class)->measure($view, $width),
                'unit' => 'mm',
            ],
            margins: ['top' => 0, 'right' => 0, 'bottom' => 0, 'left' => 0, 'unit' => 'mm'],
            metadata: [
                'title' => 'Invoice '.$invoice->invoice_number,
                'creator' => 'Forkiva',
            ],
        ));
    }

    /**
     * Store invoice as pdf file
     *
     * @throws Throwable
     */
    private function saveInvoiceFile(Invoice $invoice): string
    {
        $pdfContent = $this->pdfGenerator->generate(new PdfRenderRequest(
            documentType: PdfDocumentType::Invoice,
            view: 'pdf::invoices.pdf',
            data: ['invoice' => $invoice, 'taxSummary' => $this->taxSummary($invoice)],
            margins: ['top' => 10, 'right' => 10, 'bottom' => 10, 'left' => 10, 'unit' => 'mm'],
            metadata: [
                'title' => 'Invoice '.$invoice->invoice_number,
                'creator' => 'Forkiva',
            ],
        ));

        $path = "invoices/$invoice->invoice_number.pdf";
        $disk = 'local';

        if (Storage::disk($disk)->put($path, $pdfContent)) {
            $invoice->update(['file_info' => [
                'disk' => $disk,
                'path' => $path,
            ]]);
        }

        return $pdfContent;
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function taxSummary(Invoice $invoice)
    {
        // GST is split into CGST + SGST, or IGST when the buyer is in another state than the seller.
        $rows = GstBreakdown::split(
            TaxSummary::summarize($invoice->allTaxes, 'invoice_line_id')->all(),
            $invoice->seller?->state,
            $invoice->buyer?->state,
        );

        return collect($rows)
            ->map(fn (array $tax) => [
                ...$tax,
                'amount' => new Money($tax['amount'], $tax['currency']),
            ]);
    }
}
