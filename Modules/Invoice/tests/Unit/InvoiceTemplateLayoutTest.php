<?php

namespace Modules\Invoice\Tests\Unit;

use Modules\Invoice\Support\InvoiceTemplateLayout;
use PHPUnit\Framework\TestCase;

class InvoiceTemplateLayoutTest extends TestCase
{
    public function test_default_layout_contains_every_block_visible(): void
    {
        $layout = InvoiceTemplateLayout::default();

        $this->assertCount(count(InvoiceTemplateLayout::keys()), $layout['blocks']);
        foreach ($layout['blocks'] as $block) {
            $this->assertTrue($block['visible']);
        }
    }

    public function test_out_of_page_positions_are_clamped_to_the_page(): void
    {
        $layout = InvoiceTemplateLayout::normalize(['blocks' => [
            ['key' => 'items', 'x' => 500, 'y' => -5, 'w' => 2, 'h' => 999, 'visible' => false, 'font' => 9],
        ]]);

        $items = collect($layout['blocks'])->firstWhere('key', 'items');
        $this->assertSame(205.0, $items['x']);
        $this->assertSame(0.0, $items['y']);
        $this->assertSame(5.0, $items['w']);
        $this->assertSame(297.0, $items['h']);
        $this->assertSame(1.8, $items['font']);
        $this->assertFalse($items['visible']);
    }

    public function test_missing_blocks_are_filled_from_defaults(): void
    {
        $layout = InvoiceTemplateLayout::normalize(['blocks' => []]);

        $this->assertCount(count(InvoiceTemplateLayout::keys()), $layout['blocks']);
        $logo = collect($layout['blocks'])->firstWhere('key', 'logo');
        $this->assertSame((float) InvoiceTemplateLayout::defaults()['logo']['x'], $logo['x']);
    }

    public function test_unknown_block_keys_are_dropped(): void
    {
        $layout = InvoiceTemplateLayout::normalize(['blocks' => [
            ['key' => 'script_tag', 'x' => 1, 'y' => 1, 'w' => 10, 'h' => 10],
        ]]);

        $this->assertNull(collect($layout['blocks'])->firstWhere('key', 'script_tag'));
        $this->assertCount(count(InvoiceTemplateLayout::keys()), $layout['blocks']);
    }
}
