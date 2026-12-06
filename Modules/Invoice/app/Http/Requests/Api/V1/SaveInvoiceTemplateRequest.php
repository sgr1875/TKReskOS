<?php

namespace Modules\Invoice\Http\Requests\Api\V1;

use Illuminate\Validation\Rule;
use Modules\Core\Http\Requests\Request;
use Modules\Invoice\Enums\InvoicePaperSize;
use Modules\Invoice\Support\InvoiceTemplateLayout;

class SaveInvoiceTemplateRequest extends Request
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $paperSizes = InvoicePaperSize::values();
        $isThermal = $this->input('paper_size') !== null && $this->input('paper_size') !== 'A4';

        $rules = [
            'name' => 'required|string|max:120',
            'paper_size' => ['required', Rule::in($paperSizes)],
            'layout' => 'nullable|array',
            'layout.blocks' => 'required_with:layout|array|max:30',
            'layout.blocks.*.key' => ['required', 'string', Rule::in(InvoiceTemplateLayout::allKeys(InvoicePaperSize::Paper80mm))],
            'layout.blocks.*.visible' => 'nullable|boolean',
            'layout.blocks.*.font' => 'nullable|numeric|min:'.InvoiceTemplateLayout::MIN_FONT.'|max:'.InvoiceTemplateLayout::MAX_FONT,
            'layout.blocks.*.title' => 'nullable|string|max:'.InvoiceTemplateLayout::TITLE_MAX,
            'layout.blocks.*.body' => 'nullable|string|max:'.InvoiceTemplateLayout::BODY_MAX,
        ];

        // A4 blocks are placed on the page, so they also need a position and size.
        if (! $isThermal) {
            $rules['layout.blocks.*.key'] = ['required', 'string', Rule::in(InvoiceTemplateLayout::allKeys(InvoicePaperSize::A4))];
            $rules['layout.blocks.*.x'] = 'required|numeric|min:0|max:'.InvoiceTemplateLayout::PAGE_WIDTH;
            $rules['layout.blocks.*.y'] = 'required|numeric|min:0|max:'.InvoiceTemplateLayout::PAGE_HEIGHT;
            $rules['layout.blocks.*.w'] = 'required|numeric|min:'.InvoiceTemplateLayout::MIN_SIZE.'|max:'.InvoiceTemplateLayout::PAGE_WIDTH;
            $rules['layout.blocks.*.h'] = 'required|numeric|min:'.InvoiceTemplateLayout::MIN_SIZE.'|max:'.InvoiceTemplateLayout::PAGE_HEIGHT;
        }

        return $rules;
    }

    /** {@inheritDoc} */
    protected function availableAttributes(): string
    {
        return 'invoice::invoices.templates';
    }
}
