<?php

namespace Modules\Delivery\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Delivery\Models\Delivery;
use Modules\Delivery\Models\DeliveryCodHandover;
use Modules\Delivery\Models\DeliveryPayoutBatch;
use Modules\Delivery\Models\DeliveryPayoutIssue;
use Modules\Delivery\Models\DeliveryDriverEarning;
use Modules\Delivery\Models\Rider;
use Modules\Delivery\Services\FinancialsService;
use Modules\Support\ApiResponse;

/** Driver earnings, cash-on-delivery balances and handovers for the admin Financials screens. */
class FinancialsController
{
    public function __construct(private FinancialsService $financials) {}

    /** One row per driver of the branch: delivered orders, earnings and cash owed in the period. */
    public function summary(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $riders = Rider::query()
            ->where('branch_id', $data['branch_id'])
            ->where('onboarding_status', Rider::APPROVED)
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'is_active']);

        $rows = $riders->map(function (Rider $rider) use ($data) {
            $delivered = Delivery::query()
                ->where('rider_id', $rider->id)
                ->where('status', Delivery::DELIVERED)
                ->when(! empty($data['from']), fn ($q) => $q->where('delivered_at', '>=', $data['from'].' 00:00:00'))
                ->when(! empty($data['to']), fn ($q) => $q->where('delivered_at', '<=', $data['to'].' 23:59:59'))
                ->count();

            return [
                'rider_id' => $rider->id,
                'name' => $rider->name,
                'phone' => $rider->phone,
                'is_active' => (bool) $rider->is_active,
                'delivered' => $delivered,
                'earnings' => $this->financials->earningsTotal($rider->id, $data['from'] ?? null, $data['to'] ?? null),
                'cod_owed' => $this->financials->codBalance($rider->id),
            ];
        });

        return ApiResponse::success(body: $rows->values());
    }

    /** A driver's earning lines and cash handovers. */
    public function ledger(Request $request, int $riderId): JsonResponse
    {
        $rider = Rider::query()->findOrFail($riderId);
        $earnings = DeliveryDriverEarning::query()
            ->where('rider_id', $rider->id)
            ->orderByDesc('id')
            ->limit(300)
            ->get();
        $handovers = DeliveryCodHandover::query()
            ->where('rider_id', $rider->id)
            ->orderByDesc('id')
            ->limit(300)
            ->get();

        return ApiResponse::success(body: [
            'rider_id' => $rider->id,
            'name' => $rider->name,
            'cod_owed' => $this->financials->codBalance($rider->id),
            'unpaid' => $this->financials->unpaidTotal($rider->id),
            'earnings' => $earnings,
            'handovers' => $handovers,
            'payouts' => DeliveryPayoutBatch::query()->where('rider_id', $rider->id)->orderByDesc('id')->limit(100)->get(),
            'issues' => DeliveryPayoutIssue::query()->where('rider_id', $rider->id)->orderByDesc('id')->limit(100)->get(),
        ]);
    }

    public function recordHandover(Request $request): JsonResponse
    {
        $data = $request->validate([
            'rider_id' => ['required', 'integer', 'exists:delivery_riders,id'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $rider = Rider::query()->findOrFail($data['rider_id']);

        $handover = $this->financials->recordHandover(
            $rider,
            (float) $data['amount'],
            $request->user()?->name,
            $data['notes'] ?? null,
        );

        return ApiResponse::success(
            message: 'Cash handover recorded.',
            body: ['handover' => $handover, 'cod_owed' => $this->financials->codBalance($rider->id)],
        );
    }

    public function voidEarning(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $earning = DeliveryDriverEarning::query()->findOrFail($id);

        $updated = $this->financials->voidEarning($earning, $data['reason']);

        return ApiResponse::success(message: 'Earning voided.', body: $updated);
    }

    /** Mark a driver's unpaid earnings in a date range as paid, in one batch. */
    public function createPayout(Request $request): JsonResponse
    {
        $data = $request->validate([
            'rider_id' => ['required', 'integer', 'exists:delivery_riders,id'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'reference' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $rider = Rider::query()->findOrFail($data['rider_id']);

        $batch = $this->financials->createPayout(
            $rider,
            $data['from'],
            $data['to'],
            $data['reference'] ?? null,
            $data['notes'] ?? null,
            $request->user()?->name,
        );

        return ApiResponse::success(message: 'Payout recorded.', body: $batch);
    }

    /** Driver payout issues, optionally only open ones. */
    public function issues(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'status' => ['nullable', 'in:open,resolved'],
        ]);

        $rows = DeliveryPayoutIssue::query()
            ->with('rider:id,name')
            ->where('branch_id', $data['branch_id'])
            ->when(! empty($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->orderByDesc('id')
            ->limit(300)
            ->get();

        return ApiResponse::success(body: $rows);
    }

    public function raiseIssue(Request $request): JsonResponse
    {
        $data = $request->validate([
            'rider_id' => ['required', 'integer', 'exists:delivery_riders,id'],
            'message' => ['required', 'string', 'max:500'],
            'earning_id' => ['nullable', 'integer', 'exists:delivery_driver_earnings,id'],
        ]);
        $rider = Rider::query()->findOrFail($data['rider_id']);

        $issue = $this->financials->raiseIssue($rider, $data['message'], $data['earning_id'] ?? null, $request->user()?->name);

        return ApiResponse::success(message: 'Payout issue logged.', body: $issue);
    }

    public function resolveIssue(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['resolution' => ['required', 'string', 'max:255']]);
        $issue = DeliveryPayoutIssue::query()->findOrFail($id);

        return ApiResponse::success(message: 'Issue resolved.', body: $this->financials->resolveIssue($issue, $data['resolution']));
    }

    /** Day-by-day delivered orders, fees, COD collected and earnings for a date range (max 366 days). */
    public function analytics(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.now()->addYear()->format('Y-m-d')],
        ]);
        if (\Carbon\Carbon::parse($data['from'])->diffInDays($data['to']) > 366) {
            return ApiResponse::errors(['to' => ['Choose a range of 366 days or less.']], 'Choose a range of 366 days or less.', 422);
        }

        $days = $this->financials->dailyAnalytics((int) $data['branch_id'], $data['from'], $data['to']);

        return ApiResponse::success(body: [
            'days' => $days,
            'totals' => [
                'delivered' => array_sum(array_column($days, 'delivered')),
                'delivery_fees' => round(array_sum(array_column($days, 'delivery_fees')), 2),
                'cod_collected' => round(array_sum(array_column($days, 'cod_collected')), 2),
                'earnings' => round(array_sum(array_column($days, 'earnings')), 2),
            ],
        ]);
    }
}
