<?php

namespace Modules\Order\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Core\Http\Controllers\Controller;
use Modules\DailyFinance\Models\DayClosing;
use Modules\Order\Enums\AggregatorPlatform;
use Modules\Order\Models\AggregatorSettlement;
use Modules\Order\Services\Aggregator\AggregatorReconciliation;
use Modules\Support\ApiResponse;

/**
 * Records what each platform actually paid for a business day. Locked once that day is closed.
 */
class AggregatorSettlementController extends Controller
{
    public function __construct(private AggregatorReconciliation $reconciliation) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => 'required|integer|exists:branches,id',
            'date' => 'required|date_format:Y-m-d',
        ]);

        return ApiResponse::success($this->reconciliation->forDay((int) $data['branch_id'], $data['date']));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => 'required|integer|exists:branches,id',
            'date' => 'required|date_format:Y-m-d',
            'platform' => 'required|in:'.implode(',', AggregatorPlatform::values()),
            'received_amount' => 'required|numeric|min:0|max:99999999999999',
            'reference' => 'nullable|string|max:120',
        ]);

        abort_if(
            DayClosing::query()->where('branch_id', $data['branch_id'])->whereDate('date', $data['date'])->exists(),
            409,
            'This day is already closed. Settlement amounts are locked.',
        );

        AggregatorSettlement::query()->updateOrCreate(
            [
                'branch_id' => $data['branch_id'],
                'business_date' => $data['date'],
                'platform' => $data['platform'],
            ],
            [
                'received_amount' => round((float) $data['received_amount'], 2),
                'reference' => $data['reference'] ?: null,
                'created_by' => $request->user()?->id,
                'updated_by' => $request->user()?->id,
            ],
        );

        return ApiResponse::success(
            $this->reconciliation->forDay((int) $data['branch_id'], $data['date']),
            message: 'Settlement saved.',
        );
    }
}
