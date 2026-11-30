<?php

namespace Modules\Order\tests\Unit;

use Carbon\CarbonImmutable;
use Modules\Order\Support\KioskHours;
use PHPUnit\Framework\TestCase;

class KioskHoursTest extends TestCase
{
    private const TZ = 'Asia/Kolkata';

    private function hours(): array
    {
        $day = ['closed' => false, 'open' => '10:00', 'close' => '22:00'];

        return array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], $day) + [];
    }

    private function at(string $when): CarbonImmutable
    {
        return CarbonImmutable::parse($when, self::TZ);
    }

    public function test_open_when_no_hours_saved(): void
    {
        $status = KioskHours::status(null, self::TZ, $this->at('2026-11-25 03:00'));

        $this->assertTrue($status['open']);
        $this->assertNull($status['closes_at']);
    }

    public function test_open_inside_window_and_reports_closing_time(): void
    {
        $status = KioskHours::status($this->hours(), self::TZ, $this->at('2026-11-25 12:00'));

        $this->assertTrue($status['open']);
        $this->assertSame($this->at('2026-11-25 22:00')->toIso8601String(), $status['closes_at']);
    }

    public function test_closed_before_opening_and_reports_next_opening(): void
    {
        $status = KioskHours::status($this->hours(), self::TZ, $this->at('2026-11-25 08:00'));

        $this->assertFalse($status['open']);
        $this->assertSame($this->at('2026-11-25 10:00')->toIso8601String(), $status['opens_at']);
    }

    public function test_closed_after_closing_opens_next_morning(): void
    {
        $status = KioskHours::status($this->hours(), self::TZ, $this->at('2026-11-25 23:00'));

        $this->assertFalse($status['open']);
        $this->assertSame($this->at('2026-11-26 10:00')->toIso8601String(), $status['opens_at']);
    }

    public function test_closing_exactly_at_close_time_is_closed(): void
    {
        $status = KioskHours::status($this->hours(), self::TZ, $this->at('2026-11-25 22:00'));

        $this->assertFalse($status['open']);
    }

    public function test_closed_weekday_is_skipped_for_next_opening(): void
    {
        $hours = $this->hours();
        $hours['wed'] = ['closed' => true];

        // Tuesday night: Wednesday is closed, so the next opening is Thursday.
        $status = KioskHours::status($hours, self::TZ, $this->at('2026-11-24 23:00'));

        $this->assertFalse($status['open']);
        $this->assertSame($this->at('2026-11-26 10:00')->toIso8601String(), $status['opens_at']);
    }

    public function test_overnight_window_is_open_after_midnight(): void
    {
        $hours = $this->hours();
        $hours['wed'] = ['closed' => false, 'open' => '18:00', 'close' => '02:00'];

        // Wednesday 18:00 to Thursday 02:00. Thursday 01:00 is still inside it.
        $status = KioskHours::status($hours, self::TZ, $this->at('2026-11-26 01:00'));

        $this->assertTrue($status['open']);
        $this->assertSame($this->at('2026-11-26 02:00')->toIso8601String(), $status['closes_at']);
    }

    public function test_all_days_closed_reports_no_opening(): void
    {
        $hours = array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], ['closed' => true]);

        $status = KioskHours::status($hours, self::TZ, $this->at('2026-11-25 12:00'));

        $this->assertFalse($status['open']);
        $this->assertNull($status['opens_at']);
    }
}
