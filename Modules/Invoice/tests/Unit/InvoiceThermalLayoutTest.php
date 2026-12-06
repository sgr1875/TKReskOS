<?php

namespace Modules\Invoice\Tests\Unit;

use Modules\Invoice\Enums\InvoicePaperSize;
use Modules\Invoice\Support\InvoiceTemplateLayout;
use PHPUnit\Framework\TestCase;

class InvoiceThermalLayoutTest extends TestCase
{
    public function test_thermal_default_lists_every_block_in_print_order(): void
    {
        $layout = InvoiceTemplateLayout::defaultFor(InvoicePaperSize::Paper80mm);

        $this->assertSame(InvoiceTemplateLayout::thermalOrder(), array_column($layout['blocks'], 'key'));
        foreach ($layout['blocks'] as $block) {
            $this->assertTrue($block['visible']);
            $this->assertArrayNotHasKey('x', $block);
        }
    }

    public function test_submitted_order_is_kept_and_missing_blocks_are_appended(): void
    {
        $layout = InvoiceTemplateLayout::normalizeThermal(['blocks' => [
            ['key' => 'totals', 'visible' => true, 'font' => 1],
            ['key' => 'logo', 'visible' => false, 'font' => 1],
        ]]);

        $keys = array_column($layout['blocks'], 'key');
        $this->assertSame(['totals', 'logo'], array_slice($keys, 0, 2));
        $this->assertCount(count(InvoiceTemplateLayout::thermalOrder()), $keys);
        $this->assertFalse($layout['blocks'][1]['visible']);
    }

    public function test_unknown_and_duplicate_blocks_are_dropped_and_font_is_clamped(): void
    {
        $layout = InvoiceTemplateLayout::normalizeThermal(['blocks' => [
            ['key' => 'script_tag', 'visible' => true, 'font' => 1],
            ['key' => 'items', 'visible' => true, 'font' => 9],
            ['key' => 'items', 'visible' => false, 'font' => 1],
        ]]);

        $this->assertNull(collect($layout['blocks'])->firstWhere('key', 'script_tag'));
        $items = collect($layout['blocks'])->firstWhere('key', 'items');
        $this->assertSame(1.8, $items['font']);
        $this->assertTrue($items['visible']);
        $this->assertCount(count(InvoiceTemplateLayout::thermalOrder()), $layout['blocks']);
    }

    public function test_a4_and_thermal_key_sets_are_chosen_by_paper(): void
    {
        $this->assertSame(InvoiceTemplateLayout::keys(), InvoiceTemplateLayout::keysFor(InvoicePaperSize::A4));
        $this->assertSame(InvoiceTemplateLayout::thermalOrder(), InvoiceTemplateLayout::keysFor(InvoicePaperSize::Paper58mm));
        $this->assertSame(58, InvoicePaperSize::Paper58mm->widthMm());
        $this->assertSame(80, InvoicePaperSize::Paper80mm->widthMm());
    }
}
