<?php

namespace Modules\Delivery\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Delivery\Services\IncentiveService;
use Modules\Support\ApiResponse;

/** Branch-wide daily, weekly and monthly targets and the bonus for each. Applies to every driver. */
class IncentiveSettingsController
{
    public function __construct(private IncentiveService $incentives) {}

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate(['branch_id' => ['required', 'integer', 'exists:branches,id']]);

        return ApiResponse::success(body: $this->incentives->rules((int) $data['branch_id']));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'daily_target' => ['required', 'integer', 'min:0', 'max:500'],
            'daily_bonus' => ['required', 'numeric', 'min:0', 'max:100000'],
            'weekly_target' => ['required', 'integer', 'min:0', 'max:3000'],
            'weekly_bonus' => ['required', 'numeric', 'min:0', 'max:100000'],
            'monthly_target' => ['required', 'integer', 'min:0', 'max:12000'],
            'monthly_bonus' => ['required', 'numeric', 'min:0', 'max:100000'],
        ]);

        $rules = $this->incentives->rules((int) $data['branch_id']);
        $rules->update(collect($data)->except('branch_id')->all());

        return ApiResponse::success(message: 'Incentive rules saved. They apply to all drivers.', body: $rules->refresh());
    }
}
