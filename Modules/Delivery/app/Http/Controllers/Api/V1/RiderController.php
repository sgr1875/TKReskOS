<?php

namespace Modules\Delivery\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Delivery\Models\Delivery;
use Modules\Delivery\Models\Rider;
use Modules\Delivery\Services\DeliveryService;
use Modules\Delivery\Services\DispatchService;
use Modules\Delivery\Services\DriverOnboardingService;
use Modules\Delivery\Services\DriverStatsService;
use Modules\Delivery\Services\IncentiveService;
use Modules\Delivery\Support\DriverDocumentRules;
use Modules\Support\ApiResponse;

class RiderController
{
    public function __construct(
        private DeliveryService $deliveries,
        private DriverOnboardingService $onboarding,
        private DispatchService $dispatch,
        private DriverStatsService $stats,
        private IncentiveService $incentives,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['branch_id' => ['required', 'integer', 'exists:branches,id']]);

        $riders = Rider::query()
            ->where('branch_id', $data['branch_id'])
            ->withCount(['deliveries as rides_count' => fn ($q) => $q->where('status', Delivery::DELIVERED)])
            ->orderBy('name')
            ->get();

        // Each driver's progress against the branch rules (daily, weekly, monthly) and their tier.
        $rules = $this->incentives->rules((int) $data['branch_id']);
        foreach ($riders as $rider) {
            $rider->setAttribute('progress', $this->incentives->progress($rider, $rules));
        }

        return ApiResponse::success(body: $riders);
    }

    /** Staff add a driver. Same details and documents as self sign-up; the driver is approved straight away. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:120'],
            'gender' => ['required', 'in:'.implode(',', Rider::GENDERS)],
            'phone' => ['required', 'string', 'max:20'],
            'pin' => ['required', 'digits:4'],
        ]);
        $documents = DriverDocumentRules::validate($request);

        $phone = $this->deliveries->canonicalPhone($data['phone']);
        if (Rider::query()->where('branch_id', $data['branch_id'])->whereIn('phone', [$phone, substr($phone, -10)])->exists()) {
            return ApiResponse::errors(['phone' => ['A driver with this phone number already exists.']], 'A driver with this phone number already exists.', 422);
        }

        $rider = DB::transaction(function () use ($data, $phone, $documents) {
            $rider = Rider::create([
                'branch_id' => $data['branch_id'],
                'name' => $data['name'],
                'gender' => $data['gender'],
                'phone' => $phone,
                'pin_hash' => bcrypt($data['pin']),
                'is_active' => true,
                'onboarding_status' => Rider::APPROVED,
            ]);

            return $this->onboarding->attachDocuments($rider, $documents['numbers'], $documents['files']);
        });

        return ApiResponse::success(message: 'Driver added.', body: $rider, code: 201);
    }

    /** Approve an application once its documents are checked. */
    public function approve(Request $request, int $id): JsonResponse
    {
        $rider = Rider::query()->findOrFail($id);
        $rider = $this->onboarding->approve($rider);

        return ApiResponse::success(message: 'Driver approved.', body: $rider);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $rider = Rider::query()->findOrFail($id);
        $rider = $this->onboarding->reject($rider, $data['reason']);

        return ApiResponse::success(message: 'Application rejected. The driver can upload documents again.', body: $rider);
    }

    /** Identity images are served from the private disk to staff only. */
    public function document(Request $request, int $id, string $type): Response
    {
        abort_unless(in_array($type, DriverOnboardingService::DOCUMENT_TYPES, true), 404);
        $rider = Rider::query()->findOrFail($id);
        $path = $this->onboarding->documentPath($rider, $type);
        abort_if($path === null || ! Storage::disk(DriverOnboardingService::DOCUMENT_DISK)->exists($path), 404);

        return Storage::disk(DriverOnboardingService::DOCUMENT_DISK)->response($path, null, [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Edit name, PIN, enabled state, and optionally replace all documents (all three must be sent together). */
    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'gender' => ['nullable', 'in:'.implode(',', Rider::GENDERS)],
            'phone' => ['nullable', 'string', 'max:20'],
            'tier' => ['nullable', 'in:'.implode(',', [...Rider::TIERS, 'auto'])],
            'is_active' => ['nullable', 'boolean'],
            'is_online' => ['nullable', 'boolean'],
            'pin' => ['nullable', 'digits:4'],
        ]);
        $rider = Rider::query()->findOrFail($id);
        $documents = DriverDocumentRules::sent($request) ? DriverDocumentRules::validate($request) : null;

        if (! empty($data['phone'])) {
            $phone = $this->deliveries->canonicalPhone($data['phone']);
            $taken = Rider::query()->where('branch_id', $rider->branch_id)->where('id', '!=', $rider->id)
                ->whereIn('phone', [$phone, substr($phone, -10)])->exists();
            if ($taken) {
                return ApiResponse::errors(['phone' => ['Another driver already uses this phone number.']], 'Another driver already uses this phone number.', 422);
            }
            $rider->phone = $phone;
        }

        $rider->fill(array_filter([
            'name' => $data['name'] ?? null,
            'gender' => $data['gender'] ?? null,
            'is_active' => $data['is_active'] ?? null,
        ], fn ($v) => $v !== null));
        if (! empty($data['pin'])) {
            $rider->pin_hash = bcrypt($data['pin']);
            $rider->api_token_hash = null;
        }
        $rider->save();

        // Duty goes through the dispatch service so a shift summary is sent when a driver is taken off duty.
        if (isset($data['is_online']) && (bool) $data['is_online'] !== (bool) $rider->is_online) {
            $rider = $this->dispatch->setOnline($rider, (bool) $data['is_online']);
        }

        if (array_key_exists('tier', $data) && $data['tier'] !== null) {
            // A chosen tier is kept until someone picks "auto" again.
            $rider = $this->incentives->setTier($rider, $data['tier'] === 'auto' ? null : $data['tier']);
        }

        if ($documents) {
            $rider = $this->onboarding->attachDocuments($rider, $documents['numbers'], $documents['files']);
        }

        return ApiResponse::success(message: 'Driver updated.', body: $rider->refresh());
    }

    /** Send this driver their shift and weekly numbers on WhatsApp now. */
    public function sendStats(Request $request, int $id): JsonResponse
    {
        $rider = Rider::query()->findOrFail($id);
        $this->stats->sendShiftSummary($rider);

        return ApiResponse::success(message: 'Numbers sent to the driver on WhatsApp.');
    }

    /** Remove a driver. Blocked while they hold a live delivery; disable them instead. */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $rider = Rider::query()->findOrFail($id);
        $this->onboarding->destroy($rider);

        return ApiResponse::success(message: 'Driver deleted.');
    }
}
