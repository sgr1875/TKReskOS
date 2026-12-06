<?php

namespace Modules\Invoice\Services\InvoiceTemplate;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Invoice\Enums\InvoicePaperSize;
use Modules\Invoice\Models\InvoiceTemplate;
use Modules\Invoice\Support\InvoiceTemplateLayout;

class InvoiceTemplateService
{
    /**
     * @return Collection<int, InvoiceTemplate>
     */
    public function list(?InvoicePaperSize $paper = null): Collection
    {
        return InvoiceTemplate::query()
            ->when($paper, fn ($query) => $query->where('paper_size', $paper->value))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }

    public function find(int $id): InvoiceTemplate
    {
        return InvoiceTemplate::query()->findOrFail($id);
    }

    /**
     * The default template for a paper size. Invoices print on A4 unless a thermal template is asked for.
     */
    public function defaultTemplate(InvoicePaperSize $paper = InvoicePaperSize::A4): ?InvoiceTemplate
    {
        return InvoiceTemplate::query()
            ->where('paper_size', $paper->value)
            ->where('is_default', true)
            ->first();
    }

    public function store(string $name, InvoicePaperSize $paper, ?array $layout = null): InvoiceTemplate
    {
        return InvoiceTemplate::query()->create([
            'name' => $name,
            'paper_size' => $paper->value,
            'layout' => InvoiceTemplateLayout::forPaper($paper, $layout ?? []),
            'is_default' => false,
        ]);
    }

    public function update(int $id, string $name, array $layout): InvoiceTemplate
    {
        $template = $this->find($id);
        $template->update([
            'name' => $name,
            'layout' => InvoiceTemplateLayout::forPaper($this->paperOf($template), $layout),
        ]);

        return $template->refresh();
    }

    public function duplicate(int $id): InvoiceTemplate
    {
        $source = $this->find($id);

        return InvoiceTemplate::query()->create([
            'name' => mb_substr($source->name.' (copy)', 0, 120),
            'paper_size' => $source->paper_size,
            'layout' => $source->layout,
            'is_default' => false,
        ]);
    }

    /**
     * Make one template the default for its paper size. Only one row per paper size may hold the flag,
     * so the others of that size are cleared in the same transaction.
     */
    public function setDefault(int $id): InvoiceTemplate
    {
        return DB::transaction(function () use ($id) {
            $template = $this->find($id);
            InvoiceTemplate::query()
                ->where('paper_size', $template->paper_size)
                ->where('is_default', true)
                ->update(['is_default' => false]);
            $template->update(['is_default' => true]);

            return $template->refresh();
        });
    }

    public function destroy(int $id): void
    {
        $this->find($id)->delete();
    }

    public function paperOf(InvoiceTemplate $template): InvoicePaperSize
    {
        return InvoicePaperSize::tryFrom((string) $template->paper_size) ?? InvoicePaperSize::A4;
    }
}
