<?php

namespace Modules\Delivery\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Delivery\Models\Delivery;
use Modules\Delivery\Models\Rider;
use Modules\Delivery\Services\DeliveryService;
use Modules\Support\ApiResponse;

class DeliveryController
{
    public function __construct(private DeliveryService $deliveries) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'status' => ['nullable', 'in:'.implode(',', Delivery::STATUSES)],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'q' => ['nullable', 'string', 'max:100'],
            'paused' => ['nullable', 'boolean'],
        ]);

        $search = trim((string) ($data['q'] ?? ''));
        $rows = Delivery::query()
            ->with('rider:id,name,phone')
            ->where('branch_id', $data['branch_id'])
            ->when(! empty($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->when(! empty($data['date']), fn ($q) => $q->whereDate('created_at', $data['date']))
            ->when(isset($data['paused']), fn ($q) => $data['paused'] ? $q->whereNotNull('paused_at') : $q->whereNull('paused_at'))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%");
                    if (ctype_digit($search)) {
                        $w->orWhere('order_id', (int) $search)->orWhere('id', (int) $search);
                    }
                });
            })
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return ApiResponse::success(body: $rows);
    }

    public function show(int $id): JsonResponse
    {
        $delivery = Delivery::query()->with(['rider:id,name,phone,latitude,longitude', 'events'])->findOrFail($id);

        return ApiResponse::success(body: $delivery);
    }

    /** Drop-off photo or failure photo uploaded by the rider. */
    public function proof(int $id): \Symfony\Component\HttpFoundation\Response
    {
        $delivery = Delivery::query()->findOrFail($id);
        $disk = \Modules\Delivery\Services\DriverOnboardingService::DOCUMENT_DISK;
        abort_if(! $delivery->proof_path || ! \Illuminate\Support\Facades\Storage::disk($disk)->exists($delivery->proof_path), 404);

        return \Illuminate\Support\Facades\Storage::disk($disk)->response($delivery->proof_path, null, ['Cache-Control' => 'private, no-store']);
    }

    public function pause(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $updated = $this->deliveries->pause(Delivery::query()->findOrFail($id), $request->user()?->name, $data['note'] ?? null);

        return ApiResponse::success(message: 'Delivery paused.', body: $updated);
    }

    public function resume(Request $request, int $id): JsonResponse
    {
        $updated = $this->deliveries->resume(Delivery::query()->findOrFail($id), $request->user()?->name);

        return ApiResponse::success(message: 'Delivery resumed.', body: $updated);
    }

    public function retry(Request $request, int $id): JsonResponse
    {
        $updated = $this->deliveries->retry(Delivery::query()->findOrFail($id), $request->user()?->name);

        return ApiResponse::success(message: 'Sent back to the driver pool.', body: $updated);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'order_id' => ['required', 'integer', 'exists:orders,id', 'unique:deliveries,order_id'],
            'source' => ['required', 'in:'.implode(',', Delivery::SOURCES)],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:1000'],
            'landmark' => ['nullable', 'string', 'max:200'],
            'order_total' => ['nullable', 'numeric', 'min:0'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0'],
            'is_cod' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $delivery = $this->deliveries->open($data, $request->user()?->name);

        return ApiResponse::success(message: 'Delivery created.', body: $delivery, code: 201);
    }

    public function assign(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['rider_id' => ['required', 'integer', 'exists:delivery_riders,id']]);
        $delivery = Delivery::query()->findOrFail($id);
        $rider = Rider::query()->findOrFail($data['rider_id']);

        $updated = $this->deliveries->assign($delivery, $rider, $request->user()?->name);

        return ApiResponse::success(message: 'Rider assigned.', body: $updated->load('rider:id,name,phone'));
    }

    public function status(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', Delivery::STATUSES)],
            'cod_collected' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $delivery = Delivery::query()->findOrFail($id);

        $updated = $this->deliveries->move(
            $delivery,
            $data['status'],
            $request->user()?->name,
            isset($data['cod_collected']) ? (float) $data['cod_collected'] : null,
            $data['note'] ?? null,
        );

        return ApiResponse::success(message: 'Status updated.', body: $updated);
    }
}
