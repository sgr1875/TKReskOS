<?php

namespace Modules\Product\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Decides whether a product can be served at a given moment.
 *
 * Rules:
 * - No serving windows for a product = served all day.
 * - Each window is [start_time, end_time). end_time NULL = until closing (end of day).
 * - Times are compared in the branch's timezone.
 */
final class ServingWindow
{
    /**
     * @param  iterable<int>  $productIds
     * @return array<int, list<array{start: string, end: ?string}>> windows keyed by product id
     */
    public static function windowsFor(iterable $productIds): array
    {
        $ids = collect($productIds)->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('product_serving_windows')
            ->whereIn('product_id', $ids)
            ->orderBy('product_id')->orderBy('sort')->orderBy('start_time')
            ->get(['product_id', 'start_time', 'end_time']);

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->product_id][] = [
                'start' => substr((string) $row->start_time, 0, 5),
                'end' => $row->end_time ? substr((string) $row->end_time, 0, 5) : null,
            ];
        }

        return $out;
    }

    /**
     * @param  list<array{start: string, end: ?string}>  $windows
     */
    public static function isServingAt(array $windows, CarbonImmutable $now): bool
    {
        if ($windows === []) {
            return true;
        }

        $minute = ((int) $now->format('H')) * 60 + (int) $now->format('i');
        foreach ($windows as $w) {
            $start = self::toMinutes($w['start']);
            $end = $w['end'] === null ? 24 * 60 : self::toMinutes($w['end']);
            if ($minute >= $start && $minute < $end) {
                return true;
            }
        }

        return false;
    }

    /**
     * Human text such as "6:00 AM – 11:00 AM, 7:00 AM – Closing". Empty for all-day items.
     *
     * @param  list<array{start: string, end: ?string}>  $windows
     */
    public static function describe(array $windows): string
    {
        return collect($windows)->map(fn ($w) => self::fmt($w['start']).' – '.($w['end'] ? self::fmt($w['end']) : 'Closing'))->implode(', ');
    }

    /** Next serving start after $now, formatted for display ("12:00 PM", or "tomorrow, 12:00 PM"). Null when no windows. */
    public static function nextStart(array $windows, CarbonImmutable $now): ?string
    {
        if ($windows === []) {
            return null;
        }
        $minute = ((int) $now->format('H')) * 60 + (int) $now->format('i');
        $starts = collect($windows)->map(fn ($w) => self::toMinutes($w['start']))->sort()->values();
        $next = $starts->first(fn ($m) => $m > $minute);
        if ($next !== null) {
            return self::fmt(sprintf('%02d:%02d', intdiv($next, 60), $next % 60));
        }

        return 'tomorrow, '.self::fmt(sprintf('%02d:%02d', intdiv($starts->first(), 60), $starts->first() % 60));
    }

    private static function toMinutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm) + [1 => 0]);

        return $h * 60 + $m;
    }

    private static function fmt(string $hhmm): string
    {
        return CarbonImmutable::createFromFormat('H:i', $hhmm)->format('g:i A');
    }
}
