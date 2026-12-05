<?php

namespace Modules\Delivery\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Delivery;
use Modules\Delivery\Models\DeliveryDriverEarning;
use Modules\Delivery\Models\DeliveryPayoutBatch;
use Modules\Delivery\Models\DeliveryPayoutIssue;
use Modules\Delivery\Models\Rider;
use Modules\Delivery\Services\DeliveryService;
use Modules\Delivery\Services\DispatchService;
use Modules\Delivery\Services\DriverOnboardingService;
use Modules\Delivery\Services\DriverStatsService;
use Modules\Delivery\Services\FinancialsService;
use Modules\Delivery\Services\IncentiveService;
use Modules\Support\ApiResponse;

/** Rider app endpoints. Each request is limited to the signed-in rider's own deliveries. */
class RiderAppController
{
    public function __construct(
        private DeliveryService $deliveries,
        private DispatchService $dispatch,
        private DriverStatsService $stats,
        private IncentiveService $incentives,
        private FinancialsService $financials,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'pin' => ['required', 'string', 'max:10'],
        ]);

        $session = $this->deliveries->riderLogin($data['phone'], $data['pin']);

        return ApiResponse::success(message: 'Signed in.', body: [
            'token' => $session['token'],
            'expires_at' => $session['expires_at'],
            'rider' => ['id' => $session['rider']->id, 'name' => $session['rider']->name, 'gender' => $session['rider']->gender],
        ]);
    }

    public function deliveries(Request $request): JsonResponse
    {
        $rider = $request->attributes->get('rider');

        $rows = Delivery::query()
            ->where('rider_id', $rider->id)
            ->whereIn('status', [Delivery::ASSIGNED, Delivery::PICKED_UP, Delivery::FAILED, Delivery::DELIVERED])
            ->where(fn ($q) => $q->whereIn('status', [Delivery::ASSIGNED, Delivery::PICKED_UP, Delivery::FAILED])
                ->orWhereDate('delivered_at', today()))
            ->orderBy('assigned_at')
            ->get(['id', 'order_id', 'status', 'customer_name', 'customer_phone', 'address', 'landmark', 'order_total', 'delivery_fee', 'is_cod', 'cod_collected', 'notes', 'assigned_at', 'picked_up_at', 'delivered_at', 'failure_reason', 'proof_path']);

        return ApiResponse::success(body: $rows);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $rider = $request->attributes->get('rider');
        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', [Delivery::PICKED_UP, Delivery::DELIVERED, Delivery::FAILED, Delivery::RETURNED])],
            'cod_collected' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:255', 'required_if:status,'.Delivery::FAILED],
        ]);

        $delivery = Delivery::query()->where('rider_id', $rider->id)->findOrFail($id);
        $updated = $this->deliveries->move(
            $delivery,
            $data['status'],
            'rider:'.$rider->name,
            isset($data['cod_collected']) ? (float) $data['cod_collected'] : null,
            $data['note'] ?? null,
        );

        return ApiResponse::success(message: 'Updated.', body: $updated);
    }

    /** Go online/offline; a location can be sent with it. */
    public function online(Request $request): JsonResponse
    {
        $rider = $request->attributes->get('rider');
        $data = $request->validate([
            'is_online' => ['required', 'boolean'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ]);
        $updated = $this->dispatch->setOnline($rider, (bool) $data['is_online'],
            isset($data['lat']) ? (float) $data['lat'] : null, isset($data['lng']) ? (float) $data['lng'] : null);

        return ApiResponse::success(message: $updated->is_online ? 'You are online.' : 'You are offline.', body: ['is_online' => $updated->is_online]);
    }

    /** Called every few seconds by the app while the driver is online. */
    public function location(Request $request): JsonResponse
    {
        $rider = $request->attributes->get('rider');
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);
        $this->dispatch->updateLocation($rider, (float) $data['lat'], (float) $data['lng']);

        return ApiResponse::success(body: ['ok' => true]);
    }

    /** Open offers for this driver. Also moves expired offers on to the next drivers. */
    public function offers(Request $request): JsonResponse
    {
        $rider = $request->attributes->get('rider');
        $this->dispatch->sweep((int) $rider->branch_id);

        return ApiResponse::success(body: $rider->is_online ? $this->dispatch->offersFor($rider) : []);
    }

    public function accept(Request $request, int $offerId): JsonResponse
    {
        $rider = $request->attributes->get('rider');
        $delivery = $this->dispatch->accept($rider, $offerId);

        return ApiResponse::success(message: 'Order accepted.', body: $delivery);
    }

    public function reject(Request $request, int $offerId): JsonResponse
    {
        $this->dispatch->reject($request->attributes->get('rider'), $offerId);

        return ApiResponse::success(message: 'Offer declined.', body: ['ok' => true]);
    }

    /** Stats for the driver app: this shift, the branch targets with progress, and the driver's tier. */
    public function stats(Request $request): JsonResponse
    {
        $rider = $request->attributes->get('rider');
        $shiftFrom = $rider->on_duty_since ?? now(DriverStatsService::TZ)->startOfDay()->utc();

        return ApiResponse::success(body: [
            'shift' => $this->stats->completed($rider, $shiftFrom, now()),
            'progress' => $this->incentives->progress($rider),
            'on_duty_since' => $rider->on_duty_since?->toIso8601String(),
            'is_online' => (bool) $rider->is_online,
            'rider' => ['name' => $rider->name, 'gender' => $rider->gender],
        ]);
    }

    /** Stores the phone's push token once Firebase is set up. */
    public function device(Request $request): JsonResponse
    {
        $rider = $request->attributes->get('rider');
        $data = $request->validate(['fcm_token' => ['required', 'string', 'max:255']]);
        $rider->update(['fcm_token' => $data['fcm_token']]);

        return ApiResponse::success(message: 'Device registered.', body: ['ok' => true]);
    }

    /**
     * Photo of the drop-off or the reason it failed. One photo per delivery; a new upload replaces the old one.
     * Stored on the private disk and only shown to the rider who delivered it and to admins.
     */
    public function proof(Request $request, int $id): JsonResponse
    {
        $rider = $request->attributes->get('rider');
        $data = $request->validate(['proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);

        $delivery = Delivery::query()->where('rider_id', $rider->id)->findOrFail($id);
        if (! in_array($delivery->status, [Delivery::PICKED_UP, Delivery::DELIVERED, Delivery::FAILED], true)) {
            throw ValidationException::withMessages(['status' => 'A photo can be added once the order is picked up.']);
        }

        $disk = DriverOnboardingService::DOCUMENT_DISK;
        $ext = strtolower($request->file('proof')->extension() ?: 'jpg');
        $path = $request->file('proof')->storeAs(
            'delivery-proofs/'.$delivery->branch_id,
            $delivery->id.'-'.Str::random(12).'.'.$ext,
            ['disk' => $disk],
        );

        if ($delivery->proof_path && Storage::disk($disk)->exists($delivery->proof_path)) {
            Storage::disk($disk)->delete($delivery->proof_path);
        }
        $delivery->update(['proof_path' => $path]);

        return ApiResponse::success(message: 'Photo saved.', body: ['ok' => true]);
    }

    /** Earning lines, with totals for the period and what is still unpaid. Amounts are in the branch currency. */
    public function earnings(Request $request): JsonResponse
    {
        $rider = $request->attributes->get('rider');
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $rows = DeliveryDriverEarning::query()
            ->with('delivery:id,order_id,delivered_at')
            ->where('rider_id', $rider->id)
            ->when(! empty($data['from']), fn ($q) => $q->where('created_at', '>=', $data['from'].' 00:00:00'))
            ->when(! empty($data['to']), fn ($q) => $q->where('created_at', '<=', $data['to'].' 23:59:59'))
            ->orderByDesc('id')->limit(200)->get()
            ->map(fn (DeliveryDriverEarning $e) => [
                'id' => $e->id,
                'order_id' => $e->delivery?->order_id,
                'delivered_at' => $e->delivery?->delivered_at?->toIso8601String(),
                'amount' => (float) $e->amount,
                'status' => $e->status,
                'paid' => $e->payout_batch_id !== null,
                'void_reason' => $e->void_reason,
            ])->values();

        return ApiResponse::success(body: [
            'rows' => $rows,
            'totals' => [
                'earned_in_period' => $this->financials->earningsTotal($rider->id, $data['from'] ?? null, $data['to'] ?? null),
                'unpaid' => $this->financials->unpaidTotal($rider->id),
                'paid_out' => round((float) DeliveryPayoutBatch::query()->where('rider_id', $rider->id)->sum('total'), 2),
                'cash_to_hand_in' => $this->financials->codBalance($rider->id),
            ],
        ]);
    }

    public function payouts(Request $request): JsonResponse
    {
        $rider = $request->attributes->get('rider');

        return ApiResponse::success(body: DeliveryPayoutBatch::query()->where('rider_id', $rider->id)
            ->orderByDesc('id')->limit(100)
            ->get(['id', 'period_from', 'period_to', 'total', 'reference', 'paid_at']));
    }

    public function payoutIssues(Request $request): JsonResponse
    {
        $rider = $request->attributes->get('rider');

        return ApiResponse::success(body: DeliveryPayoutIssue::query()->where('rider_id', $rider->id)
            ->orderByDesc('id')->limit(100)
            ->get(['id', 'earning_id', 'message', 'status', 'resolution', 'created_at', 'resolved_at']));
    }

    /** A driver reports a wrong or missing payout, optionally pointing at one of their earning lines. */
    public function raisePayoutIssue(Request $request): JsonResponse
    {
        $rider = $request->attributes->get('rider');
        $data = $request->validate([
            'message' => ['required', 'string', 'max:500'],
            'earning_id' => ['nullable', 'integer', 'exists:delivery_driver_earnings,id'],
        ]);

        $issue = $this->financials->raiseIssue($rider, $data['message'], $data['earning_id'] ?? null, 'rider:'.$rider->name);

        return ApiResponse::success(message: 'Thanks. The branch will review it.', body: $issue);
    }
}
