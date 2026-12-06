<?php

namespace Modules\Invoice\Tests\Unit;

use Modules\Invoice\Support\GstBreakdown;
use PHPUnit\Framework\TestCase;

class GstBreakdownTest extends TestCase
{
    /** @return list<array<string, mixed>> */
    private function gstRow(float $amount = 10.01, float $rate = 5.0): array
    {
        return [[
            'name' => 'GST 5%',
            'code' => 'GST_5',
            'rate' => $rate,
            'amount' => $amount,
            'currency' => 'INR',
            'scope' => 'product',
            'type' => 'inclusive',
        ]];
    }

    public function test_same_state_splits_into_equal_cgst_and_sgst(): void
    {
        $rows = GstBreakdown::split($this->gstRow(10.01), 'Karnataka', 'karnataka');

        $this->assertSame(['CGST', 'SGST'], array_column($rows, 'name'));
        $this->assertSame([2.5, 2.5], array_column($rows, 'rate'));
        $this->assertEqualsWithDelta(10.01, $rows[0]['amount'] + $rows[1]['amount'], 0.001);
    }

    public function test_different_state_uses_igst_at_full_rate(): void
    {
        $rows = GstBreakdown::split($this->gstRow(10.01), 'Karnataka', 'Kerala');

        $this->assertSame(['IGST'], array_column($rows, 'name'));
        $this->assertSame(5.0, $rows[0]['rate']);
        $this->assertSame(10.01, $rows[0]['amount']);
    }

    public function test_unknown_state_is_treated_as_local_supply(): void
    {
        $rows = GstBreakdown::split($this->gstRow(), null, 'Kerala');

        $this->assertSame(['CGST', 'SGST'], array_column($rows, 'name'));
    }

    public function test_non_gst_taxes_pass_through_unchanged(): void
    {
        $service = [[
            'name' => 'Service Charge 10%',
            'code' => 'SERVICE_10_GLOBAL',
            'rate' => 10.0,
            'amount' => 4.0,
            'currency' => 'INR',
        ]];

        $rows = GstBreakdown::split($service, 'Karnataka', 'Kerala');

        $this->assertSame($service, $rows);
    }

    public function test_odd_paisa_goes_to_cgst_like_the_accounting_postings(): void
    {
        $rows = GstBreakdown::split($this->gstRow(0.03), 'A', 'A');

        $this->assertSame(0.02, $rows[0]['amount']);
        $this->assertSame(0.01, $rows[1]['amount']);
    }
}
