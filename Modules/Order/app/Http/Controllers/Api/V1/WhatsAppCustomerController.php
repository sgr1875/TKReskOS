<?php

namespace Modules\Order\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Order\Services\WhatsApp\WhatsAppCustomerSync;
use Modules\Support\ApiResponse;

/**
 * Saves a WhatsApp number as a customer. Called by the website signup endpoints with a shared token.
 */
class WhatsAppCustomerController extends Controller
{
    public function sync(Request $request, WhatsAppCustomerSync $sync): JsonResponse
    {
        $expected = (string) config('order.whatsapp_orders.customer_sync_token', '');
        if ($expected === '') {
            return ApiResponse::errors(['token' => ['not configured']], 'Customer sync is not configured.', 503);
        }

        $given = (string) ($request->header('X-Sync-Token') ?: $request->input('token', ''));
        if (! hash_equals($expected, $given)) {
            return ApiResponse::errors(['token' => ['invalid']], 'Forbidden.', 403);
        }

        $data = $request->validate([
            'whatsapp' => ['required', 'string', 'max:30'],
            'source' => ['nullable', 'string', 'max:50'],
        ]);

        return response()->json($sync->sync($data['whatsapp'], $data['source'] ?? 'website'));
    }
}
