<?php

namespace Modules\Order\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Order\Services\OrderStatus\OrderStatusLinkService;
use Modules\Support\ApiResponse;

/**
 * Customer-facing order status. No login; the random token in the link is the only key.
 * Returns status fields only: no customer phone, no items, no amounts.
 */
class PublicOrderStatusController extends Controller
{
    public function show(string $token): JsonResponse
    {
        $order = DB::table('orders as o')
            ->leftJoin('branches as b', 'b.id', '=', 'o.branch_id')
            ->where('o.status_token', $token)
            ->first([
                'o.id', 'o.reference_no', 'o.type', 'o.status', 'o.payment_status', 'o.source',
                'o.created_at', 'o.updated_at', 'o.picked_at', 'b.name as branch_name',
            ]);

        if (! $order) {
            return response()->json(['message' => 'Order not found.'], 404);
        }

        if (OrderStatusLinkService::isExpired((string) $order->status, $order->picked_at, $order->updated_at, $order->source)) {
            return response()->json(['message' => 'This order link has expired.'], 410);
        }

        // Item-wise status: name, quantity and where each item is. No prices.
        $items = DB::table('order_products as op')
            ->leftJoin('products as p', 'p.id', '=', 'op.product_id')
            ->where('op.order_id', $order->id)
            ->orderBy('op.id')
            ->get(['op.quantity', 'op.status', 'p.name as product_name'])
            ->map(fn ($item) => [
                'name' => $this->translatedName($item->product_name) ?? 'Item',
                'quantity' => (int) $item->quantity,
                'status' => $item->status,
            ])
            ->values()
            ->all();

        return ApiResponse::success(body: [
            'reference_no' => $order->reference_no,
            'type' => $order->type,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'branch_name' => $this->translatedName($order->branch_name),
            'placed_at' => $order->created_at,
            'updated_at' => $order->updated_at,
            'items' => $items,
        ]);
    }

    /** Branch names are stored as translation JSON; show the English name, or the plain value. */
    private function translatedName(?string $name): ?string
    {
        if ($name === null || $name === '') {
            return null;
        }

        $decoded = json_decode($name, true);

        return is_array($decoded) ? ($decoded['en'] ?? reset($decoded) ?: null) : $name;
    }
}
