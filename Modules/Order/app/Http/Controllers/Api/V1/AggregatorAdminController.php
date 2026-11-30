<?php

namespace Modules\Order\Http\Controllers\Api\V1;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Core\Http\Controllers\Controller;
use Modules\Order\Enums\AggregatorPlatform;
use Modules\Order\Models\AggregatorEvent;
use Modules\Order\Models\AggregatorItemMap;
use Modules\Order\Models\AggregatorOutbox;
use Modules\Order\Services\Aggregator\AggregatorItemMapWorkspace;
use Modules\Order\Services\Aggregator\AggregatorOrderService;
use Modules\Support\ApiResponse;

/**
 * Admin screens for Swiggy / Zomato intake: event log, item map, outbound queue, and a simulated order.
 */
class AggregatorAdminController extends Controller
{
    public function events(Request $request): JsonResponse
    {
        $events = AggregatorEvent::query()
            ->when($request->filled('platform'), fn ($q) => $q->where('platform', $request->string('platform')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'platform', 'event_id', 'type', 'platform_order_id', 'status', 'order_id', 'error', 'created_at']);

        return ApiResponse::success(['events' => $events]);
    }

    public function outbox(): JsonResponse
    {
        $rows = AggregatorOutbox::query()
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'platform', 'kind', 'order_id', 'status', 'attempts', 'last_error', 'sent_at', 'created_at']);

        return ApiResponse::success(['outbox' => $rows]);
    }

    public function itemMaps(): JsonResponse
    {
        $maps = AggregatorItemMap::query()
            ->join('products', 'products.id', '=', 'aggregator_item_maps.product_id')
            ->orderBy('aggregator_item_maps.platform')
            ->orderBy('aggregator_item_maps.external_item_id')
            ->get([
                'aggregator_item_maps.id',
                'aggregator_item_maps.platform',
                'aggregator_item_maps.external_item_id',
                'aggregator_item_maps.product_id',
                'products.name as product_name',
            ]);

        return ApiResponse::success(['item_maps' => $maps->map(function ($row) {
            $name = json_decode((string) $row->product_name, true);
            $row->product_name = is_array($name) ? ($name['en'] ?? reset($name) ?: null) : $row->product_name;

            return $row;
        })->values()]);
    }

    public function saveItemMap(Request $request): JsonResponse
    {
        $data = $request->validate([
            'platform' => 'required|in:swiggy,zomato',
            'external_item_id' => 'required|string|max:120',
            'product_id' => 'required|integer|exists:products,id',
        ]);

        AggregatorItemMap::query()->updateOrCreate(
            ['platform' => $data['platform'], 'external_item_id' => trim($data['external_item_id'])],
            ['product_id' => $data['product_id']],
        );

        return ApiResponse::success(message: 'Item mapped.');
    }

    public function deleteItemMap(int $id): JsonResponse
    {
        AggregatorItemMap::query()->whereKey($id)->delete();

        return ApiResponse::success(message: 'Mapping removed.');
    }

    /** Menu mapping workspace: every active product with its Swiggy and Zomato item ids. */
    public function itemMapWorkspace(): JsonResponse
    {
        return ApiResponse::success(AggregatorItemMapWorkspace::workspace());
    }

    /** Platform items that blocked orders and still have no mapping. */
    public function itemMapUnmapped(): JsonResponse
    {
        return ApiResponse::success(['items' => AggregatorItemMapWorkspace::unmapped()]);
    }

    /** Saves the changed rows of the mapping workspace. Nothing is saved if any row conflicts. */
    public function saveItemMapWorkspace(Request $request): JsonResponse
    {
        $data = $request->validate([
            'changes' => 'required|array|min:1|max:500',
            'changes.*.product_id' => 'required|integer',
            'changes.*.platform' => 'required|in:swiggy,zomato',
            'changes.*.external_item_id' => 'nullable|string|max:120',
        ]);

        try {
            $result = AggregatorItemMapWorkspace::save($data['changes']);
        } catch (DomainException $e) {
            return ApiResponse::errors(['changes' => [$e->getMessage()]], $e->getMessage(), 422);
        }

        return ApiResponse::success($result, "Saved {$result['saved']} mapping(s), cleared {$result['cleared']}.");
    }

    /**
     * Send a test order through the same intake as the webhook. Creates a real order for the outlet.
     */
    public function simulate(Request $request, AggregatorOrderService $service): JsonResponse
    {
        $data = $request->validate([
            'platform' => 'required|in:swiggy,zomato',
            'outlet_id' => 'required|integer|exists:branches,id',
            'items' => 'required|array|min:1|max:20',
            'items.*.external_item_id' => 'required|string|max:120',
            'items.*.qty' => 'required|integer|min:1|max:99',
        ]);

        $platform = AggregatorPlatform::from($data['platform']);
        $result = $service->receive($platform, [
            'event_id' => 'ui-'.Str::uuid(),
            'type' => AggregatorOrderService::TYPE_NEW_ORDER,
            'platform_order_id' => strtoupper($platform->value).'-UI-'.random_int(1000, 9999),
            'outlet_id' => $data['outlet_id'],
            'items' => $data['items'],
        ]);

        return ApiResponse::success(['result' => $result]);
    }
}
