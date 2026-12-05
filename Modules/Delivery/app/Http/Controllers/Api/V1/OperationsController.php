<?php

namespace Modules\Delivery\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Delivery\Models\Delivery;
use Modules\Delivery\Models\Rider;
use Modules\Delivery\Services\FinancialsService;
use Modules\Support\ApiResponse;

/** Admin dashboard figures for one day and the live driver map. */
class OperationsController
{
    public function __construct(private FinancialsService $financials) {}

    public function dashboard(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $branchId = (int) $data['branch_id'];
        $date = $data['date'] ?? now()->format('Y-m-d');

        $today = Delivery::query()->where('branch_id', $branchId)->whereDate('created_at', $date);
        $byStatus = (clone $today)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        $delivered = Delivery::query()->where('branch_id', $branchId)
            ->where('status', Delivery::DELIVERED)->whereDate('delivered_at', $date)->get(['assigned_at', 'picked_up_at', 'delivered_at', 'delivery_fee', 'is_cod', 'cod_collected']);

        $minutes = $delivered->filter(fn ($d) => $d->assigned_at && $d->delivered_at)
            ->map(fn ($d) => $d->assigned_at->diffInMinutes($d->delivered_at));

        $riders = Rider::query()->where('branch_id', $branchId)->where('onboarding_status', Rider::APPROVED)->get(['id', 'is_online', 'is_active']);
        $analytics = $this->financials->dailyAnalytics($branchId, $date, $date);

        return ApiResponse::success(body: [
            'date' => $date,
            'orders' => (int) $byStatus->sum(),
            'by_status' => [
                'pending' => (int) ($byStatus[Delivery::PENDING] ?? 0),
                'assigned' => (int) ($byStatus[Delivery::ASSIGNED] ?? 0),
                'picked_up' => (int) ($byStatus[Delivery::PICKED_UP] ?? 0),
                'delivered' => (int) ($byStatus[Delivery::DELIVERED] ?? 0),
                'cancelled' => (int) ($byStatus[Delivery::CANCELLED] ?? 0),
            ],
            'paused' => (clone $today)->whereNotNull('paused_at')->whereNotIn('status', [Delivery::DELIVERED, Delivery::CANCELLED])->count(),
            'retried' => (clone $today)->where('retry_count', '>', 0)->count(),
            'avg_minutes_to_deliver' => $minutes->isEmpty() ? null : round($minutes->avg(), 1),
            'delivery_fees' => round((float) $delivered->sum('delivery_fee'), 2),
            'cod_collected' => round((float) $delivered->where('is_cod', true)->sum('cod_collected'), 2),
            'drivers_active' => $riders->where('is_active', true)->count(),
            'drivers_online' => $riders->where('is_active', true)->where('is_online', true)->count(),
            'earnings_today' => $analytics[0]['earnings'] ?? 0.0,
            'cod_owed_total' => round(array_sum(array_map(
                fn ($r) => $this->financials->codBalance($r->id),
                $riders->all(),
            )), 2),
        ]);
    }

    /** Last reported position of each approved driver, with the delivery they are carrying. */
    public function tracking(Request $request): JsonResponse
    {
        $data = $request->validate(['branch_id' => ['required', 'integer', 'exists:branches,id']]);

        $riders = Rider::query()
            ->where('branch_id', $data['branch_id'])
            ->where('onboarding_status', Rider::APPROVED)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'is_online', 'latitude', 'longitude', 'location_at']);

        $carrying = Delivery::query()
            ->where('branch_id', $data['branch_id'])
            ->whereIn('status', [Delivery::ASSIGNED, Delivery::PICKED_UP])
            ->get(['id', 'order_id', 'rider_id', 'status', 'address'])
            ->groupBy('rider_id');

        return ApiResponse::success(body: $riders->map(function (Rider $r) use ($carrying) {
            $at = $r->location_at ? \Carbon\Carbon::parse($r->location_at) : null;
            $fresh = $at !== null && $at->gte(now()->subMinutes(10));

            return [
                'rider_id' => $r->id,
                'name' => $r->name,
                'phone' => $r->phone,
                'is_online' => (bool) $r->is_online,
                'latitude' => $r->latitude !== null ? (float) $r->latitude : null,
                'longitude' => $r->longitude !== null ? (float) $r->longitude : null,
                'location_at' => $at?->toIso8601String(),
                'location_fresh' => $fresh,
                'map_url' => $r->latitude !== null ? 'https://www.openstreetmap.org/?mlat='.$r->latitude.'&mlon='.$r->longitude.'#map=16/'.$r->latitude.'/'.$r->longitude : null,
                'deliveries' => ($carrying[$r->id] ?? collect())->values(),
            ];
        })->values());
    }
}
