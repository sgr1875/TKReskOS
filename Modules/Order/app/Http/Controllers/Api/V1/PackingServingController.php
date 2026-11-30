<?php

namespace Modules\Order\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Support\ApiResponse;

/**
 * Product packing charge (per unit, takeaway) and serving windows.
 * Windows are sent as text, one per line: HH:MM-HH:MM or HH:MM-close. No lines = served all day.
 */
class PackingServingController extends Controller
{
    public function index(): JsonResponse
    {
        $products = DB::table('products')->orderBy('id')->get(['id', 'name', 'packing_charge', 'takeaway_available']);
        $windows = DB::table('product_serving_windows')->orderBy('product_id')->orderBy('sort')->orderBy('start_time')
            ->get(['product_id', 'start_time', 'end_time'])->groupBy('product_id');

        return ApiResponse::success($products->map(function ($p) use ($windows) {
            $rows = $windows[$p->id] ?? collect();

            return [
                'id' => $p->id,
                'name' => $this->label($p->name),
                'packing_charge' => (float) $p->packing_charge,
                'takeaway_available' => (bool) $p->takeaway_available,
                'windows' => $rows->map(fn ($w) => substr((string) $w->start_time, 0, 5).'-'
                    .($w->end_time ? substr((string) $w->end_time, 0, 5) : 'close'))->values(),
            ];
        })->values());
    }

    public function update(Request $request, int $productId): JsonResponse
    {
        $d = $request->validate([
            'packing_charge' => 'required|numeric|min:0|max:100000',
            'windows' => 'present|array',
            'windows.*' => 'string|max:20',
        ]);

        $ranges = [];
        foreach ($d['windows'] as $n => $line) {
            $line = trim((string) $line);
            if (! preg_match('/^(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2}|close|closing)$/i', $line, $m)) {
                throw ValidationException::withMessages(['windows' => ["Use HH:MM-HH:MM or HH:MM-close. Got: $line"]]);
            }
            $start = $this->toHms($m[1]);
            $end = preg_match('/^close/i', $m[2]) ? null : $this->toHms($m[2]);
            if ($end !== null && $end <= $start) {
                throw ValidationException::withMessages(['windows' => ["End must be after start: $line"]]);
            }
            $ranges[] = ['start_time' => $start, 'end_time' => $end, 'sort' => $n];
        }

        if (! DB::table('products')->where('id', $productId)->exists()) {
            return response()->json(['message' => 'Product not found.'], 404);
        }

        DB::transaction(function () use ($productId, $d, $ranges) {
            DB::table('products')->where('id', $productId)->update([
                'packing_charge' => round((float) $d['packing_charge'], 2),
                'updated_at' => now(),
            ]);
            DB::table('product_serving_windows')->where('product_id', $productId)->delete();
            foreach ($ranges as $r) {
                DB::table('product_serving_windows')->insert($r + ['product_id' => $productId, 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        return ApiResponse::success(['saved' => true]);
    }

    private function toHms(string $hm): string
    {
        [$h, $m] = array_map('intval', explode(':', $hm));
        if ($h > 23 || $m > 59) {
            throw ValidationException::withMessages(['windows' => ["Invalid time: $hm"]]);
        }

        return sprintf('%02d:%02d:00', $h, $m);
    }

    private function label(?string $raw): string
    {
        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? (string) ($decoded['en'] ?? reset($decoded) ?: '') : (string) $raw;
    }
}
