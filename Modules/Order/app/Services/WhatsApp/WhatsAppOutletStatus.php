<?php

namespace Modules\Order\Services\WhatsApp;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Order\Support\KioskHours;

/**
 * Whether the outlet takes WhatsApp orders right now. Uses the same rule as the kiosk: the saved weekly
 * hours, a staff temporary close, and the emergency-open override.
 */
class WhatsAppOutletStatus
{
    /** @return array{open: bool, opens_at: ?string, reason: ?string} */
    public static function for(int $branchId): array
    {
        $timezone = (string) (DB::table('branches')->where('id', $branchId)->value('timezone') ?: config('app.timezone'));
        $hours = setting('kiosk_hours');
        $temp = setting('kiosk_temp_close');

        return self::decide(
            is_array($hours) ? $hours : null,
            is_array($temp) ? $temp : null,
            (bool) setting('kiosk_emergency_open', config('kiosk.emergency_open', false)),
            $timezone,
        );
    }

    /**
     * Pure decision, kept separate from settings so it can be tested with fixed inputs.
     *
     * @param  array<string, array<string, mixed>>|null  $hours
     * @param  array<string, mixed>|null  $temp
     * @return array{open: bool, opens_at: ?string, reason: ?string}
     */
    public static function decide(?array $hours, ?array $temp, bool $emergencyOpen, string $timezone, ?CarbonImmutable $now = null): array
    {
        if ($emergencyOpen) {
            return ['open' => true, 'opens_at' => null, 'reason' => null];
        }

        if (is_array($temp) && ! empty($temp['active'])) {
            return ['open' => false, 'opens_at' => null, 'reason' => 'temporary'];
        }

        $status = KioskHours::status($hours, $timezone, $now);
        $opensAt = null;
        if (! $status['open'] && ! empty($status['opens_at'])) {
            $opensAt = CarbonImmutable::parse($status['opens_at'])->setTimezone($timezone)->format('g:i A');
        }

        return ['open' => (bool) $status['open'], 'opens_at' => $opensAt, 'reason' => $status['open'] ? null : 'hours'];
    }

    /** The "hours" line filled into the outlet_closed template. */
    public static function hoursLine(array $status): string
    {
        if ($status['reason'] === 'temporary') {
            return 'We are temporarily closed.';
        }

        return $status['opens_at'] !== null ? "We open again at {$status['opens_at']}." : '';
    }
}
