<?php

namespace Modules\Delivery\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Delivery\Models\DeliverySetting;
use Modules\Support\ApiResponse;

class DeliverySettingsController
{
    public function show(Request $request): JsonResponse
    {
        $data = $request->validate(['branch_id' => ['required', 'integer', 'exists:branches,id']]);

        return ApiResponse::success(body: DeliverySetting::forBranch((int) $data['branch_id']));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'fee_mode' => ['required', 'in:km,area'],
            'base_km' => ['required_if:fee_mode,km', 'nullable', 'numeric', 'min:0', 'max:100'],
            'base_fee' => ['required_if:fee_mode,km', 'nullable', 'numeric', 'min:0', 'max:10000'],
            'per_km_fee' => ['required_if:fee_mode,km', 'nullable', 'numeric', 'min:0', 'max:10000'],
            'max_km' => ['required_if:fee_mode,km', 'nullable', 'numeric', 'min:0.5', 'max:100'],
            'min_order' => ['required', 'numeric', 'min:0', 'max:100000'],
            'cod_enabled' => ['required', 'boolean'],
            'driver_fee_per_delivery' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'areas' => ['nullable', 'array', 'max:200'],
            'areas.*.name' => ['required_with:areas', 'string', 'max:80'],
            'areas.*.pincodes' => ['required_with:areas', 'string', 'max:300'],
            'areas.*.fee' => ['required_with:areas', 'numeric', 'min:0', 'max:10000'],
        ]);

        $settings = DeliverySetting::forBranch((int) $data['branch_id']);
        $settings->update([
            'fee_mode' => $data['fee_mode'],
            'base_km' => $data['base_km'] ?? $settings->base_km,
            'base_fee' => $data['base_fee'] ?? $settings->base_fee,
            'per_km_fee' => $data['per_km_fee'] ?? $settings->per_km_fee,
            'max_km' => $data['max_km'] ?? $settings->max_km,
            'min_order' => $data['min_order'],
            'cod_enabled' => (bool) $data['cod_enabled'],
            'driver_fee_per_delivery' => $data['driver_fee_per_delivery'] ?? $settings->driver_fee_per_delivery,
            'areas' => $data['areas'] ?? [],
        ]);

        return ApiResponse::success(message: 'Delivery settings saved.', body: $settings->refresh());
    }
}
