<?php

namespace Modules\Order\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Order\Services\WhatsApp\WhatsAppMenuTheme;
use Modules\Order\Services\WhatsApp\WhatsAppOrderBot;
use Modules\Order\Services\WhatsApp\WhatsAppOrderCancel;
use Modules\Order\Services\WhatsApp\WhatsAppPayments;
use Modules\Order\Services\WhatsApp\WhatsAppTemplates;
use Modules\Support\ApiResponse;

/** WhatsApp ordering: the Evolution webhook (public, token-checked) and the staff queue. */
class WhatsAppOrderController extends Controller
{
    /**
     * Evolution API webhook for one branch. The token comes from the "apikey" header or a "token" query value.
     */
    public function evolution(Request $request, int $branchId, WhatsAppOrderBot $bot): JsonResponse
    {
        $expected = (string) config('order.whatsapp_orders.webhook_token', '');
        if ($expected === '') {
            return ApiResponse::errors(['token' => ['not configured']], 'WhatsApp ordering is not configured.', 503);
        }

        $given = (string) ($request->header('apikey') ?: $request->query('token', ''));
        if (! hash_equals($expected, $given)) {
            return ApiResponse::errors(['token' => ['invalid']], 'Forbidden.', 403);
        }

        $status = $bot->receiveEvolution($branchId, $request->all());

        return response()->json(['status' => $status]);
    }

    /** Today's WhatsApp orders for the branch, newest first, with what staff need to accept them. */
    public function index(Request $request): JsonResponse
    {
        // A user with no branch (the owner account) sees every branch; a branch can also be passed explicitly.
        $branchId = (int) (Auth::user()?->branch_id ?: $request->integer('branch_id'));

        // WhatsApp orders only. Website orders have their own list (WebsiteOrderController).
        $query = DB::table('orders')->where('source', 'whatsapp');
        if ($branchId > 0) {
            $tz = (string) (DB::table('branches')->where('id', $branchId)->value('timezone') ?: 'UTC');
            $query->where('branch_id', $branchId)->whereDate('order_date', now($tz)->toDateString());
        } else {
            $query->whereDate('order_date', now('Asia/Kolkata')->toDateString());
        }

        $orders = $query->orderByDesc('id')
            ->get(['id', 'branch_id', 'reference_no', 'status', 'total', 'notify_whatsapp', 'created_at']);

        $counts = DB::table('order_products')
            ->whereIn('order_id', $orders->pluck('id'))
            ->selectRaw('order_id, SUM(quantity) as qty')
            ->groupBy('order_id')->pluck('qty', 'order_id');
        $payments = DB::table('wa_payments')->whereIn('order_id', $orders->pluck('id'))->get()->keyBy('order_id');

        return ApiResponse::success($orders->map(fn ($o) => [
            'id' => (int) $o->id,
            'branch_id' => (int) $o->branch_id,
            'reference_no' => (string) $o->reference_no,
            'status' => (string) $o->status,
            'total' => (float) $o->total,
            'items' => (int) ($counts[$o->id] ?? 0),
            'phone' => (string) ($o->notify_whatsapp ?? ''),
            'created_at' => (string) $o->created_at,
            'payment_status' => $payments[$o->id]->status ?? null,
            'payment_reference' => $payments[$o->id]->reference ?? null,
        ])->values());
    }

    /** Staff confirm a payment after checking the bank or UPI app. Optionally sends the order to the kitchen. */
    public function confirmPayment(int $orderId): JsonResponse
    {
        $result = WhatsAppPayments::confirm($orderId, Auth::id());
        if ($result['status'] === 'not_found') {
            return ApiResponse::errors(['order' => ['not a WhatsApp order']], 'No WhatsApp payment for this order.', 404);
        }
        if ($result['status'] === 'cancelled') {
            return ApiResponse::errors(['order' => ['cancelled']], 'This order was cancelled, so its payment cannot be confirmed.', 422);
        }

        $message = $result['sent_to_kitchen']
            ? 'Payment confirmed and the order was sent to the kitchen.'
            : 'Payment confirmed. Accept the order to send it to the kitchen.';

        return ApiResponse::success(['status' => $result['status'], 'sent_to_kitchen' => $result['sent_to_kitchen']], $message);
    }

    /** Staff cancel an unpaid WhatsApp order; the customer is told on WhatsApp. */
    public function cancelOrder(int $orderId): JsonResponse
    {
        $result = WhatsAppOrderCancel::cancel($orderId, Auth::id());
        if ($result['status'] !== 'cancelled') {
            return ApiResponse::errors(['order' => [$result['message']]], $result['message'], $result['status'] === 'not_found' ? 404 : 422);
        }

        return ApiResponse::success(['status' => $result['status']], $result['message']);
    }

    /** Branch switch: release a WhatsApp order to the kitchen when its payment is confirmed. */
    public function paymentSettings(Request $request): JsonResponse
    {
        $branchId = $this->templateBranch($request);
        if ($branchId === 0) {
            return ApiResponse::errors(['branch_id' => ['Choose a branch.']], 'No branch to edit.', 422);
        }

        if ($request->isMethod('put')) {
            $data = $request->validate(['release_on_payment' => ['required', 'boolean']]);
            DB::table('wa_payment_settings')->upsert(
                [['branch_id' => $branchId, 'release_on_payment' => $data['release_on_payment'], 'created_at' => now(), 'updated_at' => now()]],
                ['branch_id'],
                ['release_on_payment', 'updated_at'],
            );
        }

        return ApiResponse::success(['release_on_payment' => WhatsAppPayments::releaseOnPayment($branchId)]);
    }

    /** Menu card colours for the branch: the value used, the default, and the editor labels. */
    public function menuTheme(Request $request): JsonResponse
    {
        $branchId = $this->templateBranch($request);
        if ($branchId === 0) {
            return ApiResponse::errors(['branch_id' => ['Choose a branch.']], 'No branch to edit.', 422);
        }

        return ApiResponse::success([
            'colours' => WhatsAppMenuTheme::for($branchId),
            'defaults' => collect(WhatsAppMenuTheme::DEFINITIONS)->map(fn ($def) => $def[1])->all(),
            'labels' => collect(WhatsAppMenuTheme::DEFINITIONS)->map(fn ($def) => $def[0])->all(),
        ]);
    }

    public function saveMenuTheme(Request $request): JsonResponse
    {
        $branchId = $this->templateBranch($request);
        if ($branchId === 0) {
            return ApiResponse::errors(['branch_id' => ['Choose a branch.']], 'No branch to edit.', 422);
        }

        $data = $request->validate(['colours' => ['required', 'array']]);
        WhatsAppMenuTheme::save($branchId, $data['colours']);

        return ApiResponse::success(['colours' => WhatsAppMenuTheme::for($branchId)], 'Menu card colours saved.');
    }

    /** The bot's message templates for the branch: default text, current text, and whether it is overridden. */
    public function templates(Request $request): JsonResponse
    {
        $branchId = $this->templateBranch($request);
        if ($branchId === 0) {
            return ApiResponse::errors(['branch_id' => ['Choose a branch.']], 'No branch to edit.', 422);
        }

        $overrides = DB::table('wa_order_templates')->where('branch_id', $branchId)->pluck('body', 'key')->all();

        return ApiResponse::success([
            'branch_id' => $branchId,
            'templates' => collect(WhatsAppTemplates::DEFINITIONS)->map(fn ($def, $key) => [
                'key' => $key,
                'label' => $def['label'],
                'hint' => $def['hint'],
                'default' => $def['body'],
                'body' => $overrides[$key] ?? $def['body'],
                'customised' => array_key_exists($key, $overrides),
            ])->values(),
        ]);
    }

    /**
     * Saves message overrides. An empty body removes the override, so the default text is used again.
     */
    public function saveTemplates(Request $request): JsonResponse
    {
        $branchId = $this->templateBranch($request);
        if ($branchId === 0) {
            return ApiResponse::errors(['branch_id' => ['Choose a branch.']], 'No branch to edit.', 422);
        }

        $data = $request->validate([
            'templates' => ['required', 'array'],
            'templates.*.key' => ['required', 'string', 'in:'.implode(',', array_keys(WhatsAppTemplates::DEFINITIONS))],
            'templates.*.body' => ['nullable', 'string', 'max:1000'],
        ]);

        foreach ($data['templates'] as $row) {
            $body = trim((string) ($row['body'] ?? ''));
            if ($body === '' || $body === WhatsAppTemplates::DEFINITIONS[$row['key']]['body']) {
                DB::table('wa_order_templates')->where('branch_id', $branchId)->where('key', $row['key'])->delete();

                continue;
            }
            DB::table('wa_order_templates')->upsert(
                [['branch_id' => $branchId, 'key' => $row['key'], 'body' => $body, 'created_at' => now(), 'updated_at' => now()]],
                ['branch_id', 'key'],
                ['body', 'updated_at'],
            );
        }

        return ApiResponse::success(null, 'Bot messages saved.');
    }

    /** Branch for the message editor: the user's branch, the branch passed in, or the only branch. */
    private function templateBranch(Request $request): int
    {
        $id = (int) (Auth::user()?->branch_id ?: $request->integer('branch_id'));
        if ($id > 0) {
            return $id;
        }
        $branches = DB::table('branches')->pluck('id');

        return $branches->count() === 1 ? (int) $branches->first() : 0;
    }
}
