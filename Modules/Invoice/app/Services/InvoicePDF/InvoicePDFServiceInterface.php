<?php

namespace Modules\Invoice\Services\InvoicePDF;

use Illuminate\Http\Response;
use Throwable;

interface InvoicePDFServiceInterface
{
    /**
     * View invoice as pdf file
     *
     * @throws Throwable
     */
    public function view(string $uuid): Response;

    /**
     * Download invoice as pdf file
     *
     * @throws Throwable
     */
    public function download(string $uuid): Response;

    /**
     * Render the latest invoice with a template, or null when no invoice exists
     *
     * @throws Throwable
     */
    public function previewTemplate(\Modules\Invoice\Models\InvoiceTemplate $template): ?Response;

    /**
     * PDF bytes for one invoice rendered with a template, used by receipt printers that have a template selected.
     *
     * @throws Throwable
     */
    public function renderWithTemplateFor(\Modules\Invoice\Models\Invoice $invoice, \Modules\Invoice\Models\InvoiceTemplate $template): string;
}
