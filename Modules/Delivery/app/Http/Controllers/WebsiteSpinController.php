<?php

namespace Modules\Delivery\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Order\Services\Kiosk\KioskSpinWheel;
use Modules\Voucher\Models\Voucher;

/**
 * Customer website spin wheel. Opens once per paid order whose items value
 * (order total minus packing, delivery excluded) is above the kiosk threshold.
 * The server picks the prize and issues a single-use voucher for the next order.
 */
class WebsiteSpinController extends Controller
{
    /** Eligibility and the wheel segments (GET order/api/spin). */
    public function show(Request $request): JsonResponse
    {
        $order = $this->findOrder($request);
        if (! $order) {
            return response()->json(['message' => 'Order not found. Check the reference and phone number.'], 404);
        }

        $items = $this->itemsValue($order);
        $spun = $this->previousVoucher($order->reference_no) !== null;
        $reason = null;
        if ($order->payment_status !== 'paid') {
            $reason = 'The wheel opens once payment is confirmed.';
        } elseif ($items <= KioskSpinWheel::THRESHOLD) {
            $reason = 'The wheel opens for orders above Rs '.number_format(KioskSpinWheel::THRESHOLD).' before packing and delivery.';
        } elseif ($spun) {
            $reason = 'You have already spun for this order.';
        }

        return response()->json([
            'eligible' => $reason === null,
            'spun' => $spun,
            'items_value' => $items,
            'slots' => $this->slots(),
            'reason' => $reason,
        ]);
    }

    /** Spin once for this order (POST order/api/spin). Repeat calls return the same prize. */
    public function spin(Request $request): JsonResponse
    {
        $order = $this->findOrder($request);
        if (! $order) {
            return response()->json(['message' => 'Order not found. Check the reference and phone number.'], 404);
        }

        return DB::transaction(function () use ($order) {
            // Lock the order row so two taps cannot issue two prizes.
            DB::table('orders')->where('id', $order->id)->lockForUpdate()->first(['id']);

            if ($order->payment_status !== 'paid') {
                return response()->json(['message' => 'The wheel opens once payment is confirmed.'], 422);
            }
            if ($this->itemsValue($order) <= KioskSpinWheel::THRESHOLD) {
                return response()->json(['message' => 'The wheel is for orders above Rs '.number_format(KioskSpinWheel::THRESHOLD).'.'], 422);
            }

            if ($previous = $this->previousVoucher($order->reference_no)) {
                return response()->json($this->resultFromVoucher($previous));
            }

            $menuId = (int) DB::table('menus')->where('branch_id', $order->branch_id)->orderBy('id')->value('id');
            $prize = app(KioskSpinWheel::class)->spin(
                (int) $order->branch_id,
                $menuId,
                (string) $order->type,
                (string) $order->reference_no,
            );
            if ($prize === null) {
                return response()->json(['message' => 'No prize is available right now. Please contact the restaurant.'], 422);
            }

            return response()->json([
                'slot' => $prize['index'],
                'label' => $prize['label'],
                'code' => $prize['code'],
                'message' => $this->message($prize['label'], $prize['code'], $prize['reward']),
            ]);
        });
    }

    private function findOrder(Request $request): ?object
    {
        $data = $request->validate([
            'ref' => ['required', 'string', 'max:40'],
            'phone' => ['required', 'string', 'max:16'],
        ]);
        $phone = preg_replace('/\D+/', '', $data['phone']);

        return DB::table('orders')
            ->leftJoin('deliveries as d', 'd.order_id', '=', 'orders.id')
            ->where('orders.reference_no', $data['ref'])
            ->where(fn ($q) => $q->where('orders.notify_whatsapp', $phone)->orWhere('d.customer_phone', $phone))
            ->first([
                'orders.id',
                'orders.reference_no',
                'orders.branch_id',
                'orders.type',
                'orders.total',
                'orders.payment_status',
            ]);
    }

    /** Order total before delivery, excluding packing charges (tax included, as on the menu). */
    private function itemsValue(object $order): float
    {
        $packing = (float) DB::table('order_charges')
            ->where('order_id', $order->id)
            ->where('code', 'packing')
            ->sum('amount');

        return round((float) $order->total - $packing, 2);
    }

    private function previousVoucher(string $ref): ?Voucher
    {
        return Voucher::query()->where('meta->spin_order', $ref)->first();
    }

    /** @return array<int, array{label: string, kind: string}> */
    private function slots(): array
    {
        return array_values(array_map(
            fn ($p) => ['label' => $p['label'], 'kind' => $p['kind']],
            KioskSpinWheel::PRIZES,
        ));
    }

    private function resultFromVoucher(Voucher $voucher): array
    {
        $label = (string) ($voucher->meta['prize'] ?? '');
        $index = (int) array_search($label, KioskSpinWheel::segments(), true);

        return [
            'slot' => $index,
            'label' => $label,
            'code' => $voucher->code,
            'message' => $this->message($label, $voucher->code, (string) ($voucher->meta['reward'] ?? '')),
        ];
    }

    private function message(string $label, string $code, string $reward): string
    {
        $how = $reward === 'free_item'
            ? 'Your free item is added when you use this code on your next order.'
            : 'Use this code on your next order.';

        return 'You won '.$label.'. Code: '.$code.'. '.$how;
    }
}
