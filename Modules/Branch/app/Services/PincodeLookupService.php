<?php

namespace Modules\Branch\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * State, city and post-office areas for an Indian pincode, from the India Post public API.
 * Results are cached for 30 days; failed lookups are not cached so they can be retried.
 */
class PincodeLookupService
{
    private const ENDPOINT = 'https://api.postalpincode.in/pincode/';

    /** @return array{pincode: string, state: string, city: string, areas: list<string>}|null */
    public function lookup(string $pincode): ?array
    {
        $pincode = trim($pincode);
        if (! preg_match('/^\d{6}$/', $pincode)) {
            return null;
        }

        $cached = Cache::get("pincode:{$pincode}");
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $response = Http::timeout(8)->withUserAgent('Thayar-ERP/1.0')->acceptJson()->get(self::ENDPOINT.$pincode);
        } catch (Throwable) {
            return null;
        }

        $first = $response->successful() ? ($response->json()[0] ?? null) : null;
        if (! is_array($first) || ($first['Status'] ?? '') !== 'Success' || empty($first['PostOffice'])) {
            return null;
        }

        $offices = $first['PostOffice'];
        $areas = collect($offices)
            ->pluck('Name')
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $result = [
            'pincode' => $pincode,
            'state' => trim((string) ($offices[0]['State'] ?? '')),
            'city' => trim((string) ($offices[0]['District'] ?? '')),
            'areas' => $areas,
        ];

        Cache::put("pincode:{$pincode}", $result, now()->addDays(30));

        return $result;
    }
}
