<?php

namespace Modules\Branch\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Latitude and longitude for a branch address, from OpenStreetMap Nominatim (free, no API key).
 *
 * Tries the most specific address first, then looser ones (area, city, pincode) so a village or
 * unnamed lane still gets a usable point. The result says how precise it is. Nominatim allows one
 * request per second, so attempts are spaced out. Results are cached for 30 days.
 */
class BranchGeocodeService
{
    private const ENDPOINT = 'https://nominatim.openstreetmap.org/search';

    private const USER_AGENT = 'Thayar-ERP/1.0 (erp.thayar.in)';

    /**
     * @param  array{address_line1?: ?string, address_line2?: ?string, city?: ?string, state?: ?string, postal_code?: ?string}  $address
     * @return array{latitude: float, longitude: float, label: string, precision: string}|null
     */
    public function locate(array $address): ?array
    {
        $parts = array_map(fn ($v) => trim((string) $v), [
            'line1' => $address['address_line1'] ?? '',
            'line2' => $address['address_line2'] ?? '',
            'city' => $address['city'] ?? '',
            'state' => $address['state'] ?? '',
            'pin' => $address['postal_code'] ?? '',
        ]);

        $attempts = [];
        foreach ([
            ['precision' => 'exact', 'q' => $this->join([$parts['line1'], $parts['line2'], $parts['city'], $parts['state'], $parts['pin']])],
            ['precision' => 'area', 'q' => $parts['line2'] !== '' ? $this->join([$parts['line2'], $parts['city'], $parts['state'], $parts['pin']]) : ''],
            ['precision' => 'city', 'q' => $this->join([$parts['city'], $parts['state'], $parts['pin']])],
            ['precision' => 'pincode', 'q' => $this->join([$parts['pin']])],
        ] as $attempt) {
            if ($attempt['q'] !== '' && ! isset($attempts[$attempt['q']])) {
                $attempts[$attempt['q']] = $attempt;
            }
        }
        $attempts = array_values($attempts);

        foreach ($attempts as $index => $attempt) {
            $query = $attempt['q'].', India';
            $key = 'geocode:'.md5(mb_strtolower($query));

            $hit = Cache::get($key);
            if ($hit === null) {
                if ($index > 0) {
                    usleep(1100000); // Nominatim: one request per second
                }
                $hit = $this->search($query);
                if ($hit !== null) {
                    Cache::put($key, $hit, now()->addDays(30));
                }
            }

            if ($hit !== null) {
                return ['precision' => $attempt['precision']] + $hit;
            }
        }

        return null;
    }

    /** @return array{latitude: float, longitude: float, label: string}|null */
    private function search(string $query): ?array
    {
        try {
            $response = Http::withUserAgent(self::USER_AGENT)->timeout(10)->acceptJson()->get(self::ENDPOINT, [
                'q' => $query,
                'format' => 'jsonv2',
                'limit' => 1,
                'countrycodes' => 'in',
            ]);
        } catch (Throwable) {
            return null;
        }

        $first = $response->successful() ? ($response->json()[0] ?? null) : null;
        if (! is_array($first) || ! isset($first['lat'], $first['lon'])) {
            return null;
        }

        return [
            'latitude' => round((float) $first['lat'], 7),
            'longitude' => round((float) $first['lon'], 7),
            'label' => (string) ($first['display_name'] ?? $query),
        ];
    }

    /** @param  list<string>  $parts */
    private function join(array $parts): string
    {
        return implode(', ', array_values(array_filter(array_map('trim', $parts), fn ($p) => $p !== '')));
    }
}
