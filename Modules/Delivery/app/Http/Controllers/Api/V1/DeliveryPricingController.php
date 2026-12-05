<?php

namespace Modules\Delivery\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Delivery\Models\DeliveryPeakSurcharge;
use Modules\Delivery\Models\DeliveryZone;
use Modules\Support\ApiResponse;

/** Delivery zones (radius or polygon, each with its own fee) and peak-time surcharges. */
class DeliveryPricingController
{
    public function zones(Request $request): JsonResponse
    {
        $data = $request->validate(['branch_id' => ['required', 'integer', 'exists:branches,id']]);

        return ApiResponse::success(body: DeliveryZone::query()->where('branch_id', $data['branch_id'])->orderBy('id')->get());
    }

    public function storeZone(Request $request): JsonResponse
    {
        $zone = new DeliveryZone();
        $zone->fill(['branch_id' => $this->branchId($request)] + $this->zoneData($request, null));
        $zone->save();

        return ApiResponse::success(message: 'Zone saved.', body: $zone);
    }

    public function updateZone(Request $request, int $id): JsonResponse
    {
        $zone = DeliveryZone::query()->findOrFail($id);
        $zone->update($this->zoneData($request, $zone));

        return ApiResponse::success(message: 'Zone saved.', body: $zone->refresh());
    }

    public function destroyZone(int $id): JsonResponse
    {
        DeliveryZone::query()->findOrFail($id)->delete();

        return ApiResponse::success(message: 'Zone deleted.');
    }

    public function surcharges(Request $request): JsonResponse
    {
        $data = $request->validate(['branch_id' => ['required', 'integer', 'exists:branches,id']]);

        return ApiResponse::success(body: DeliveryPeakSurcharge::query()->where('branch_id', $data['branch_id'])->orderBy('id')->get());
    }

    public function storeSurcharge(Request $request): JsonResponse
    {
        $rule = new DeliveryPeakSurcharge();
        $rule->fill(['branch_id' => $this->branchId($request)] + $this->surchargeData($request));
        $rule->save();

        return ApiResponse::success(message: 'Peak surcharge saved.', body: $rule);
    }

    public function updateSurcharge(Request $request, int $id): JsonResponse
    {
        $rule = DeliveryPeakSurcharge::query()->findOrFail($id);
        $rule->update($this->surchargeData($request));

        return ApiResponse::success(message: 'Peak surcharge saved.', body: $rule->refresh());
    }

    public function destroySurcharge(int $id): JsonResponse
    {
        DeliveryPeakSurcharge::query()->findOrFail($id)->delete();

        return ApiResponse::success(message: 'Peak surcharge deleted.');
    }

    private function branchId(Request $request): int
    {
        return (int) $request->validate(['branch_id' => ['required', 'integer', 'exists:branches,id']])['branch_id'];
    }

    private function zoneData(Request $request, ?DeliveryZone $zone): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(['radius', 'polygon'])],
            'center_lat' => ['required_if:type,radius', 'nullable', 'numeric', 'between:-90,90'],
            'center_lng' => ['required_if:type,radius', 'nullable', 'numeric', 'between:-180,180'],
            'radius_km' => ['required_if:type,radius', 'nullable', 'numeric', 'min:0.1', 'max:200'],
            'polygon' => ['required_if:type,polygon', 'nullable', 'array', 'min:3', 'max:500'],
            'polygon.*' => ['array', 'size:2'],
            'polygon.*.0' => ['numeric', 'between:-90,90'],
            'polygon.*.1' => ['numeric', 'between:-180,180'],
            'fee' => ['required', 'numeric', 'min:0', 'max:10000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return [
            'name' => $data['name'],
            'type' => $data['type'],
            'center_lat' => $data['type'] === 'radius' ? $data['center_lat'] : null,
            'center_lng' => $data['type'] === 'radius' ? $data['center_lng'] : null,
            'radius_km' => $data['type'] === 'radius' ? $data['radius_km'] : null,
            'polygon' => $data['type'] === 'polygon' ? array_values($data['polygon']) : null,
            'fee' => $data['fee'],
            'is_active' => (bool) ($data['is_active'] ?? $zone?->is_active ?? true),
        ];
    }

    private function surchargeData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'weekdays' => ['required', 'array', 'min:1', 'max:7'],
            'weekdays.*' => ['integer', 'between:0,6'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
            'type' => ['required', Rule::in([DeliveryPeakSurcharge::FIXED, DeliveryPeakSurcharge::PERCENT])],
            'amount' => ['required', 'numeric', 'min:0', 'max:10000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return [
            'name' => $data['name'],
            'weekdays' => array_values(array_unique(array_map('intval', $data['weekdays']))),
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'type' => $data['type'],
            'amount' => $data['amount'],
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }
}
