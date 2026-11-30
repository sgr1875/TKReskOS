<?php

namespace Modules\Order\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Support\ApiResponse;
use Modules\Support\DateRange;

/**
 * Public token board. Shows only token numbers, status and VIP flag for today's active orders in one branch.
 * It carries no customer, price or item data.
 */
class PublicTokenBoardController extends Controller
{
    public function index(int $branchId): JsonResponse
    {
        $branch = DB::table('branches')->where('id', $branchId)->first(['id', 'name']);

        if (! $branch) {
            return ApiResponse::errors(['branch_id' => ['Branch not found.']], 'Branch not found.', 404);
        }

        $orders = DB::table('orders')
            ->where('branch_id', $branchId)
            ->where('order_date', '>=', DateRange::start(today()))
            ->where('order_date', '<', DateRange::endExclusive(today()))
            ->whereIn('status', ['confirmed', 'preparing', 'ready'])
            ->orderByDesc('is_vip')
            ->orderBy('order_date')
            ->orderBy('id')
            ->get(['order_number', 'status', 'is_vip']);

        return ApiResponse::success([
            'branch_name' => $this->translatedName($branch->name),
            'tokens' => $orders->map(fn ($order) => [
                'token' => $order->order_number,
                'status' => $order->status === 'ready' ? 'ready' : 'preparing',
                'is_vip' => (bool) $order->is_vip,
            ])->values(),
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
