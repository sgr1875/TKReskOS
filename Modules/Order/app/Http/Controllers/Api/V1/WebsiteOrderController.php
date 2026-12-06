<?php

namespace Modules\Order\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Order\Enums\OrderSource;
use Modules\Order\Listeners\SendWebsiteOrderCompletedWhatsApp;
use Modules\Order\Services\Order\OrderServiceInterface;
use Modules\Order\Services\WhatsApp\WhatsAppOrderCancel;
use Modules\Order\Services\WhatsApp\WhatsAppPayments;
use Modules\Order\Services\WhatsApp\WhatsAppTemplates;
use Modules\Sms\Services\WhatsApp\WhatsAppService;
use Modules\Support\ApiResponse;
use Throwable;

/** Website orders only: today's orders placed on the website, and the staff actions on them. */
class WebsiteOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // A user with no branch (the owner account) sees every branch; a branch can also be passed explicitly.
        $branchId = (int) (Auth::user()?->branch_id ?: $request->integer('branch_id'));

        $query = DB::table('orders')->where('source', OrderSource::Website->value);
        if ($branchId > 0) {
            $tz = (string) (DB::table('branches')->where('id', $branchId)->value('timezone') ?: 'UTC');
            $query->where('branch_id', $branchId)->whereDate('order_date', now($tz)->toDateString());
        } else {
            $query->whereDate('order_date', now('Asia/Kolkata')->toDateString());
        }

        $orders = $query->orderByDesc('id')
            ->get(['id', 'branch_id', 'reference_no', 'type', 'status', 'payment_status', 'total', 'notify_whatsapp', 'created_at']);

        $counts = DB::table('order_products')
            ->whereIn('order_id', $orders->pluck('id'))
            ->selectRaw('order_id, SUM(quantity) as qty')
            ->groupBy('order_id')->pluck('qty', 'order_id');

        // Delivery for each order: the driver (if any), who gave it to them, and the offers still open.
        $deliveries = DB::table('deliveries as d')
            ->leftJoin('delivery_riders as r', 'r.id', '=', 'd.rider_id')
            ->whereIn('d.order_id', $orders->pluck('id'))
            ->orderByDesc('d.id')
            ->get(['d.id', 'd.order_id', 'd.status', 'd.rider_id', 'r.name as rider_name'])
            ->unique('order_id')->keyBy('order_id');
        $offers = DB::table('delivery_offers')
            ->whereIn('delivery_id', $deliveries->pluck('id'))
            ->selectRaw('delivery_id, COUNT(*) as offered, SUM(status = "sent") as open')
            ->groupBy('delivery_id')->get()->keyBy('delivery_id');
        $assignedBy = DB::table('delivery_events')
            ->whereIn('delivery_id', $deliveries->pluck('id'))->where('status', 'assigned')
            ->orderByDesc('id')->get(['delivery_id', 'actor'])->unique('delivery_id')->pluck('actor', 'delivery_id');

        return ApiResponse::success($orders->map(function ($o) use ($counts, $deliveries, $offers, $assignedBy) {
            $d = $deliveries[$o->id] ?? null;
            $delivery = null;
            if ($d) {
                $actor = (string) ($assignedBy[$d->id] ?? '');
                $delivery = [
                    'id' => (int) $d->id,
                    'status' => (string) $d->status,
                    'driver' => $d->rider_name,
                    'accepted_by' => $d->rider_id === null ? null : (str_starts_with($actor, 'rider:') ? 'driver' : 'staff'),
                    'offered_to' => (int) ($offers[$d->id]->offered ?? 0),
                    'offers_open' => (int) ($offers[$d->id]->open ?? 0),
                ];
            }

            return [
                'id' => (int) $o->id,
                'branch_id' => (int) $o->branch_id,
                'reference_no' => (string) $o->reference_no,
                'type' => (string) $o->type,
                'status' => (string) $o->status,
                'payment_status' => (string) $o->payment_status,
                'total' => (float) $o->total,
                'items' => (int) ($counts[$o->id] ?? 0),
                'phone' => (string) ($o->notify_whatsapp ?? ''),
                'created_at' => (string) $o->created_at,
                'delivery' => $delivery,
            ];
        })->values());
    }

    /** Staff accept a pending website order: it is confirmed and sent to the kitchen. The customer is told on WhatsApp. */
    public function accept(int $orderId): JsonResponse
    {
        $order = $this->websiteOrder($orderId);
        if ($order === null) {
            return ApiResponse::errors(['order' => ['not found']], 'That website order was not found.', 404);
        }
        if ($order->status !== 'pending') {
            return ApiResponse::errors(['status' => [$order->status]], "Only pending orders can be accepted (status: {$order->status}).", 422);
        }

        try {
            app(OrderServiceInterface::class)->moveToNextStatus($orderId);
        } catch (Throwable $e) {
            return ApiResponse::errors(['order' => [$e->getMessage()]], 'Could not accept this order.', 422);
        }

        $notified = $this->notifyCustomer($orderId, 'order_accepted', withAmount: false);

        return ApiResponse::success(
            ['status' => 'confirmed', 'notified' => $notified],
            $notified ? 'Order accepted. The customer was notified on WhatsApp.' : 'Order accepted. The WhatsApp message could not be sent.',
        );
    }

    /** Staff confirm the UPI payment after checking the bank or UPI app. The customer is told on WhatsApp. */
    public function confirmPayment(int $orderId): JsonResponse
    {
        if ($this->websiteOrder($orderId) === null) {
            return ApiResponse::errors(['order' => ['not found']], 'That website order was not found.', 404);
        }

        // Website UPI orders always get a payment record. No record means cash (pay on delivery or at the counter).
        $hasPayment = DB::table('wa_payments')->where('order_id', $orderId)->exists();
        if (! $hasPayment) {
            return $this->releaseCashOrder($orderId);
        }

        $wasPaid = DB::table('wa_payments')->where('order_id', $orderId)->value('status') === WhatsAppPayments::PAID;
        $result = WhatsAppPayments::confirm($orderId, Auth::id());
        if ($result['status'] === 'not_found') {
            return ApiResponse::errors(['order' => ['no payment record']], 'This website order has no payment record to confirm.', 422);
        }

        $notified = $wasPaid ? false : $this->notifyCustomer($orderId, 'payment_confirmed', withAmount: true);

        $message = $result['sent_to_kitchen']
            ? 'Payment confirmed and the order was sent to the kitchen.'
            : 'Payment confirmed.';

        return ApiResponse::success(
            ['status' => $result['status'], 'sent_to_kitchen' => $result['sent_to_kitchen'], 'notified' => $notified],
            $wasPaid ? 'This order was already paid.' : $message.($notified ? ' The customer was notified on WhatsApp.' : ' The WhatsApp message could not be sent.'),
        );
    }

    /** Staff cancel an unpaid website order. The customer is told on WhatsApp (same as the WhatsApp queue). */
    public function cancel(int $orderId): JsonResponse
    {
        $result = WhatsAppOrderCancel::cancel($orderId, Auth::id(), [OrderSource::Website->value]);
        if ($result['status'] !== 'cancelled') {
            return ApiResponse::errors(['order' => [$result['message']]], $result['message'], $result['status'] === 'not_found' ? 404 : 422);
        }

        return ApiResponse::success(['status' => 'cancelled'], $result['message']);
    }

    /**
     * Cash order: nothing to confirm online. An accepted order goes to the kitchen; payment stays unpaid
     * until the driver or counter collects the cash.
     */
    private function releaseCashOrder(int $orderId): JsonResponse
    {
        $status = (string) DB::table('orders')->where('id', $orderId)->value('status');
        if ($status === 'pending') {
            return ApiResponse::errors(['status' => ['pending']], 'Accept this order first. Then it can go to the kitchen.', 422);
        }
        if ($status !== 'confirmed') {
            return ApiResponse::success(['status' => $status, 'payment' => 'cash', 'sent_to_kitchen' => false, 'notified' => false],
                'Cash order. It is already '.$status.'; collect the cash when it is delivered.');
        }

        try {
            app(OrderServiceInterface::class)->moveToNextStatus($orderId);
        } catch (Throwable $e) {
            return ApiResponse::errors(['order' => [$e->getMessage()]], 'Could not send this order to the kitchen.', 422);
        }

        return ApiResponse::success(['status' => 'sent_to_kitchen', 'payment' => 'cash', 'sent_to_kitchen' => true, 'notified' => false],
            'Cash on delivery: the order was sent to the kitchen. Collect the cash when it is delivered.');
    }

    private function websiteOrder(int $orderId): ?object
    {
        return DB::table('orders')
            ->where('id', $orderId)
            ->where('source', OrderSource::Website->value)
            ->first(['id', 'branch_id', 'status', 'reference_no', 'total', 'notify_whatsapp']);
    }

    /** Sends a branch message to the customer's number. Returns false when there is no number or sending fails. */
    private function notifyCustomer(int $orderId, string $templateKey, bool $withAmount): bool
    {
        $order = DB::table('orders as o')
            ->join('branches as b', 'b.id', '=', 'o.branch_id')
            ->where('o.id', $orderId)
            ->first(['o.branch_id', 'o.reference_no', 'o.total', 'o.notify_whatsapp', 'b.currency']);

        if ($order === null || trim((string) $order->notify_whatsapp) === '') {
            return false;
        }

        $vars = ['reference' => (string) $order->reference_no];
        if ($withAmount) {
            $vars['amount'] = $order->currency.' '.number_format((float) $order->total, 2);
        }

        try {
            $whatsapp = app(WhatsAppService::class)->forBranch((int) $order->branch_id);
            if (! $whatsapp->enabled()) {
                return false;
            }

            $whatsapp->sendText(
                SendWebsiteOrderCompletedWhatsApp::whatsappNumber((string) $order->notify_whatsapp),
                WhatsAppTemplates::render((int) $order->branch_id, $templateKey, $vars),
            );

            return true;
        } catch (Throwable $e) {
            Log::warning('Website order WhatsApp notice failed.', ['order_id' => $orderId, 'template' => $templateKey, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
