<?php

namespace Modules\Delivery\Services;

use Illuminate\Support\Facades\DB;
use Modules\Delivery\Models\DeliveryPeakSurcharge;
use Modules\Delivery\Models\DeliverySetting;
use Modules\Delivery\Models\DeliveryZone;

/**
 * Delivery fee for one order.
 * - km mode: straight-line distance from the branch, times a road factor, charged in slabs.
 * - area mode: the customer's pincode must be listed in an area, which sets the fee.
 * - zones: when the branch has active zones (radius or polygon), they replace the modes above: the first zone that
 *   contains the address sets the fee, and an address outside every zone is not delivered.
 * A peak surcharge for the current day and time is added on top of any deliverable fee (the highest one applies).
 * No map or routing API is called, so there is no key, quota or paid service. Road distance is an estimate.
 */
class DeliveryFeeService
{
    /** Straight-line distance is multiplied by this to approximate the road distance. */
    private const ROAD_FACTOR = 1.3;

    /** @return array{deliverable: bool, mode: string, fee: float, distance_km: ?float, area: ?string, reason: ?string, surcharge: float} */
    public function quote(int $branchId, ?float $lat, ?float $lng, ?string $pincode): array
    {
        $settings = DeliverySetting::forBranch($branchId);
        $zones = DeliveryZone::query()->where('branch_id', $branchId)->where('is_active', true)->orderBy('id')->get();

        if ($zones->isNotEmpty()) {
            $result = $this->byZone($zones, $lat, $lng);
        } else {
            $result = $settings->fee_mode === 'area'
                ? $this->byArea($settings, $pincode)
                : $this->byDistance($settings, $branchId, $lat, $lng);
        }

        $surcharge = $result['deliverable'] ? $this->peakSurcharge($branchId, $result['fee'], now()) : 0.0;
        $result['surcharge'] = $surcharge;
        $result['fee'] = round($result['fee'] + $surcharge, 2);

        return $result;
    }

    /** @param \Illuminate\Support\Collection<int, DeliveryZone> $zones */
    private function byZone($zones, ?float $lat, ?float $lng): array
    {
        if ($lat === null || $lng === null) {
            return $this->result(false, 'zone', 0, null, null, 'Share your location to get the delivery fee.');
        }

        foreach ($zones as $zone) {
            $inside = $zone->type === 'polygon'
                ? $this->insidePolygon($lat, $lng, (array) $zone->polygon)
                : ($zone->center_lat !== null && $zone->center_lng !== null
                    && $this->haversineKm((float) $zone->center_lat, (float) $zone->center_lng, $lat, $lng) <= (float) $zone->radius_km);

            if ($inside) {
                return $this->result(true, 'zone', (float) $zone->fee, null, (string) $zone->name, null);
            }
        }

        return $this->result(false, 'zone', 0, null, null, 'We do not deliver to this location yet.');
    }

    /** Ray casting: true when the point lies inside the polygon given as [[lat, lng], ...]. */
    public function insidePolygon(float $lat, float $lng, array $polygon): bool
    {
        $points = array_values(array_filter($polygon, fn ($p) => is_array($p) && count($p) === 2));
        $inside = false;
        $n = count($points);
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            [$yi, $xi] = [(float) $points[$i][0], (float) $points[$i][1]];
            [$yj, $xj] = [(float) $points[$j][0], (float) $points[$j][1]];
            $crosses = ($yi > $lat) !== ($yj > $lat)
                && $lng < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12) + $xi;
            if ($crosses) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    /** The highest active surcharge whose day and time window contains $at. Overnight windows (end before start) are supported. */
    public function peakSurcharge(int $branchId, float $fee, \DateTimeInterface $at): float
    {
        $time = $at->format('H:i');
        $day = (int) $at->format('w');
        $best = 0.0;

        DeliveryPeakSurcharge::query()->where('branch_id', $branchId)->where('is_active', true)->get()
            ->each(function (DeliveryPeakSurcharge $rule) use ($day, $time, $fee, &$best) {
                if (! in_array($day, array_map('intval', (array) $rule->weekdays), true)) {
                    return;
                }
                $start = (string) $rule->start_time;
                $end = (string) $rule->end_time;
                $inWindow = $start <= $end
                    ? ($time >= $start && $time < $end)
                    : ($time >= $start || $time < $end);
                if (! $inWindow || $start === $end) {
                    return;
                }
                $amount = $rule->type === DeliveryPeakSurcharge::PERCENT
                    ? $fee * (float) $rule->amount / 100
                    : (float) $rule->amount;
                $best = max($best, round($amount, 2));
            });

        return $best;
    }

    private function byArea(DeliverySetting $settings, ?string $pincode): array
    {
        $pin = trim((string) $pincode);
        foreach ((array) $settings->areas as $area) {
            $pins = array_map('trim', explode(',', (string) ($area['pincodes'] ?? '')));
            if ($pin !== '' && in_array($pin, $pins, true)) {
                return $this->result(true, 'area', (float) ($area['fee'] ?? 0), null, (string) ($area['name'] ?? ''), null);
            }
        }

        return $this->result(false, 'area', 0, null, null, 'We do not deliver to this pincode yet.');
    }

    private function byDistance(DeliverySetting $settings, int $branchId, ?float $lat, ?float $lng): array
    {
        if ($lat === null || $lng === null) {
            return $this->result(false, 'km', 0, null, null, 'Share your location to get the delivery fee.');
        }

        $branch = DB::table('branches')->where('id', $branchId)->first(['latitude', 'longitude']);
        if (! $branch || $branch->latitude === null || $branch->longitude === null) {
            return $this->result(false, 'km', 0, null, null, 'Branch location is not set. Please call the restaurant.');
        }

        $road = $this->haversineKm((float) $branch->latitude, (float) $branch->longitude, $lat, $lng) * self::ROAD_FACTOR;
        $road = round($road, 2);

        if ($road > (float) $settings->max_km) {
            return $this->result(false, 'km', 0, $road, null, 'This address is outside our delivery range.');
        }

        $fee = $road <= (float) $settings->base_km
            ? (float) $settings->base_fee
            : (float) $settings->base_fee + ($road - (float) $settings->base_km) * (float) $settings->per_km_fee;

        return $this->result(true, 'km', round($fee, 2), $road, null, null);
    }

    private function result(bool $ok, string $mode, float $fee, ?float $km, ?string $area, ?string $reason): array
    {
        return ['deliverable' => $ok, 'mode' => $mode, 'fee' => $fee, 'distance_km' => $km, 'area' => $area, 'reason' => $reason, 'surcharge' => 0.0];
    }

    public function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }
}
