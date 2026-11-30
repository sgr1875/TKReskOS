<?php

namespace Modules\Order\Support;

use Carbon\CarbonImmutable;

/**
 * Works out whether the kiosk is open, and when it next opens or closes.
 *
 * Hours are stored per weekday (keys mon..sun) as ['closed' => bool, 'open' => 'HH:MM', 'close' => 'HH:MM'].
 * A close time earlier than the open time means the day runs past midnight.
 * With no hours saved, the kiosk stays open at all times.
 */
final class KioskHours
{
    private const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /**
     * @param  array<string, array{closed?: bool, open?: string, close?: string}>|null  $hours
     * @return array{open: bool, opens_at: ?string, closes_at: ?string, now: string, timezone: string}
     */
    public static function status(?array $hours, string $timezone, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone($timezone);
        $base = ['now' => $now->toIso8601String(), 'timezone' => $timezone];

        if (empty($hours)) {
            return $base + ['open' => true, 'opens_at' => null, 'closes_at' => null];
        }

        $nextOpen = null;
        // Yesterday covers windows that run past midnight into today.
        for ($offset = -1; $offset <= 7; $offset++) {
            $day = $now->startOfDay()->addDays($offset);
            $window = self::windowFor($hours, $day);
            if ($window === null) {
                continue;
            }

            [$start, $end] = $window;
            if ($now->greaterThanOrEqualTo($start) && $now->lessThan($end)) {
                return $base + ['open' => true, 'opens_at' => null, 'closes_at' => $end->toIso8601String()];
            }
            if ($start->greaterThan($now) && $nextOpen === null) {
                $nextOpen = $start;
            }
        }

        return $base + ['open' => false, 'opens_at' => $nextOpen?->toIso8601String(), 'closes_at' => null];
    }

    /**
     * The latest moment, at or before now, that is $afterMinutes past a closing time.
     * Returns null when no closing time has passed yet, or when no hours are saved.
     *
     * @param  array<string, array{closed?: bool, open?: string, close?: string}>|null  $hours
     */
    public static function lastCloseAt(?array $hours, string $timezone, int $afterMinutes, ?CarbonImmutable $now = null): ?CarbonImmutable
    {
        if (empty($hours)) {
            return null;
        }

        $now = ($now ?? CarbonImmutable::now())->setTimezone($timezone);
        $latest = null;
        for ($offset = -8; $offset <= 0; $offset++) {
            $window = self::windowFor($hours, $now->startOfDay()->addDays($offset));
            if ($window === null) {
                continue;
            }
            $reset = $window[1]->addMinutes($afterMinutes);
            if ($reset->lessThanOrEqualTo($now) && ($latest === null || $reset->greaterThan($latest))) {
                $latest = $reset;
            }
        }

        return $latest;
    }

    /**
     * @param  array<string, array{closed?: bool, open?: string, close?: string}>  $hours
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    private static function windowFor(array $hours, CarbonImmutable $day): ?array
    {
        $config = $hours[self::DAYS[$day->dayOfWeekIso - 1]] ?? null;
        if (! is_array($config) || ! empty($config['closed']) || empty($config['open']) || empty($config['close'])) {
            return null;
        }

        $start = $day->setTimeFromTimeString($config['open'].':00');
        $end = $day->setTimeFromTimeString($config['close'].':00');
        if ($end->lessThanOrEqualTo($start)) {
            $end = $end->addDay();
        }

        return [$start, $end];
    }
}
