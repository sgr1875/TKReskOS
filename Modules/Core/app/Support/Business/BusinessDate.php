<?php

namespace Modules\Core\Support\Business;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Business date for a transaction (BUSINESS-DATE-001).
 *
 * A business day starts at the branch's configured time, in the branch's timezone.
 * A sale at 01:30 on a day whose cutoff is 04:00 belongs to the previous business day.
 * The default cutoff of 00:00:00 is a placeholder until the owner decides the shift
 * definition (plan decision D-06).
 */
final class BusinessDate
{
    public const DEFAULT_DAY_STARTS_AT = '00:00:00';

    public static function for(DateTimeInterface $at, string $timezone, string $dayStartsAt = self::DEFAULT_DAY_STARTS_AT): string
    {
        $local = CarbonImmutable::instance($at)->setTimezone($timezone);

        [$hour, $minute, $second] = self::parseTime($dayStartsAt);

        $cutoff = $local->setTime($hour, $minute, $second);

        return ($local < $cutoff ? $cutoff->subDay() : $cutoff)->toDateString();
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function parseTime(string $time): array
    {
        $parts = array_map('intval', explode(':', $time));

        if (count($parts) < 2 || $parts[0] < 0 || $parts[0] > 23 || $parts[1] < 0 || $parts[1] > 59) {
            throw new \InvalidArgumentException("Invalid business day start time: {$time}");
        }

        return [$parts[0], $parts[1], $parts[2] ?? 0];
    }
}
