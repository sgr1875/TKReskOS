<?php

namespace Modules\SalesInsights\Tests\Unit;

use Carbon\CarbonImmutable;
use Modules\SalesInsights\Services\SalesInsightsService;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class SalesInsightsRangeTest extends TestCase
{
    #[Test]
    public function it_defaults_to_today_in_india_time(): void
    {
        [$from, $to] = app(SalesInsightsService::class)->resolveRange(null, null);

        $today = CarbonImmutable::now('Asia/Kolkata')->toDateString();

        $this->assertSame($today, $from->toDateString());
        $this->assertSame($today, $to->toDateString());
    }

    #[Test]
    public function it_rejects_a_range_that_ends_before_it_starts(): void
    {
        $this->expectException(RuntimeException::class);

        app(SalesInsightsService::class)->resolveRange('2026-11-26', '2026-11-24');
    }

    #[Test]
    public function it_accepts_a_range_just_under_the_day_cap(): void
    {
        [$from, $to] = app(SalesInsightsService::class)->resolveRange('2026-01-01', '2026-12-31');

        $this->assertSame('2026-01-01', $from->toDateString());
        $this->assertSame('2026-12-31', $to->toDateString());
    }

    #[Test]
    public function it_rejects_a_range_of_the_cap_or_more(): void
    {
        $this->expectException(RuntimeException::class);

        app(SalesInsightsService::class)->resolveRange('2026-01-01', '2027-01-02');
    }
}
