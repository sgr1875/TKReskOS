<?php

namespace Modules\Core\Tests\Unit;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Modules\Core\Support\Business\BusinessDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BusinessDateTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}>
     */
    public static function cases(): array
    {
        return [
            'midday with midnight cutoff is the same day' => ['2026-11-23 10:00:00', 'Asia/Kolkata', 'Asia/Kolkata', '00:00:00', '2026-11-23'],
            'before a 04:00 cutoff belongs to the previous day' => ['2026-11-23 01:30:00', 'Asia/Kolkata', 'Asia/Kolkata', '04:00:00', '2026-11-22'],
            'exactly at the cutoff starts the new day' => ['2026-11-23 04:00:00', 'Asia/Kolkata', 'Asia/Kolkata', '04:00:00', '2026-11-23'],
            'just before the cutoff stays on the previous day' => ['2026-11-23 03:59:59', 'Asia/Kolkata', 'Asia/Kolkata', '04:00:00', '2026-11-22'],
            'UTC 22:00 is 03:30 IST, still the previous day' => ['2026-11-22 22:00:00', 'UTC', 'Asia/Kolkata', '04:00:00', '2026-11-22'],
            'UTC 23:00 is 04:30 IST, the new day' => ['2026-11-22 23:00:00', 'UTC', 'Asia/Kolkata', '04:00:00', '2026-11-23'],
            'month boundary rolls back correctly' => ['2026-12-01 02:00:00', 'Asia/Kolkata', 'Asia/Kolkata', '04:00:00', '2026-11-30'],
        ];
    }

    #[DataProvider('cases')]
    public function test_business_date_follows_branch_timezone_and_day_start(string $at, string $inputTz, string $branchTz, string $dayStart, string $expected): void
    {
        $instant = CarbonImmutable::parse($at, $inputTz);

        $this->assertSame($expected, BusinessDate::for($instant, $branchTz, $dayStart));
    }

    public function test_default_day_start_is_midnight(): void
    {
        $this->assertSame('2026-11-23', BusinessDate::for(CarbonImmutable::parse('2026-11-23 00:00:00', 'Asia/Kolkata'), 'Asia/Kolkata'));
    }

    public function test_invalid_day_start_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BusinessDate::for(CarbonImmutable::parse('2026-11-23 10:00:00', 'UTC'), 'UTC', '25:00:00');
    }
}
