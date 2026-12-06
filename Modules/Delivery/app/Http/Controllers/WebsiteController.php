<?php

namespace Modules\Delivery\Http\Controllers;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Delivery\Models\Delivery;
use Modules\Delivery\Models\DeliverySetting;
use Modules\Delivery\Services\DeliveryFeeService;
use Modules\Delivery\Services\DeliveryService;
use Modules\Delivery\Services\DispatchService;
use Modules\Order\Services\Kiosk\KioskOrderService;
use Modules\Order\Services\WhatsApp\WhatsAppOrderBot;
use Modules\Order\Services\WhatsApp\WhatsAppPayments;
use Modules\Sms\Services\WhatsApp\WhatsAppService;
use Throwable;

/** Customer website: menu, fee quote, order placement and order status. Public, no staff login. */
class WebsiteController extends Controller
{
    public function __construct(
        private DeliveryFeeService $fees,
        private DeliveryService $deliveries,
        private KioskOrderService $orders,
        private WhatsAppOrderBot $bot,
    ) {}

    public function page(Request $request): View
    {
        $branchId = $this->branchId($request);
        $settings = DeliverySetting::forBranch($branchId);
        $branch = DB::table('branches')->where('id', $branchId)->first(['name', 'address_line1', 'city', 'phone', 'latitude', 'longitude']);
        $name = $this->branchName($branch);
        $items = $this->menuWithImages($branchId);
        $categories = $this->categoriesFor($items);

        return view('delivery::website', [
            'branchId' => $branchId,
            'brand' => $name,
            'address' => trim(implode(', ', array_filter([$branch->address_line1 ?? null, $branch->city ?? null]))),
            'phone' => (string) ($branch->phone ?? ''),
            'mapLat' => is_numeric($branch->latitude ?? null) ? (float) $branch->latitude : null,
            'mapLng' => is_numeric($branch->longitude ?? null) ? (float) $branch->longitude : null,
            'items' => $items,
            'categories' => $categories,
            'codEnabled' => (bool) $settings->cod_enabled,
            'feeMode' => $settings->fee_mode,
            'minOrder' => (float) $settings->min_order,
            'upiId' => (string) setting('upi_id', ''),
            'upiName' => (string) (setting('upi_payee_name') ?: $name),
            'accepting' => \Modules\Setting\Support\OnlineChannelAvailability::isOpen('website'),
            'closedMessage' => \Modules\Setting\Support\OnlineChannelAvailability::CLOSED_MESSAGE,
        ]);
    }

    public function quote(Request $request): JsonResponse
    {
        if (! \Modules\Setting\Support\OnlineChannelAvailability::isOpen('website')) {
            throw ValidationException::withMessages(['branch_id' => \Modules\Setting\Support\OnlineChannelAvailability::CLOSED_MESSAGE]);
        }

        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'fulfilment' => ['nullable', 'in:delivery,takeaway'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'pincode' => ['nullable', 'string', 'max:10'],
            'subtotal' => ['required', 'numeric', 'min:0'],
        ]);

        $settings = DeliverySetting::forBranch((int) $data['branch_id']);
        if (($data['fulfilment'] ?? 'delivery') === 'takeaway') {
            return response()->json(['deliverable' => true, 'fee' => 0.0, 'distance_km' => null, 'area' => null, 'mode' => 'takeaway', 'reason' => null, 'min_order' => 0.0, 'cod_enabled' => (bool) $settings->cod_enabled]);
        }
        $fee = $this->fees->quote((int) $data['branch_id'], $this->num($data['lat'] ?? null), $this->num($data['lng'] ?? null), $data['pincode'] ?? null);
        $minOk = (float) $data['subtotal'] >= (float) $settings->min_order;

        return response()->json([
            'deliverable' => $fee['deliverable'] && $minOk,
            'fee' => $fee['fee'],
            'distance_km' => $fee['distance_km'],
            'area' => $fee['area'],
            'mode' => $fee['mode'],
            'reason' => $fee['reason'] ?? (! $minOk ? 'Minimum order is '.number_format((float) $settings->min_order, 2).'.' : null),
            'min_order' => (float) $settings->min_order,
            'cod_enabled' => (bool) $settings->cod_enabled,
        ]);
    }

    public function place(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'fulfilment' => ['nullable', 'in:delivery,takeaway'],
            'items' => ['required', 'array', 'min:1', 'max:40'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:20'],
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'min:8', 'max:16'],
            'address' => ['required_if:fulfilment,delivery', 'nullable', 'string', 'max:500'],
            'landmark' => ['nullable', 'string', 'max:120'],
            'pincode' => ['nullable', 'string', 'max:10'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'payment' => ['required', 'in:upi,cod'],
            'utr' => ['nullable', 'string', 'max:40'],
            'save_address' => ['nullable', 'boolean'],
            'spin_code' => ['nullable', 'string', 'max:40'],
        ]);

        $branchId = (int) $data['branch_id'];
        $phone = preg_replace('/\D+/', '', $data['phone']);
        if (strlen($phone) !== 10 || ! preg_match('/^[6-9]/', $phone)) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid 10-digit mobile number.']);
        }
        $settings = DeliverySetting::forBranch($branchId);

        if (! \Modules\Setting\Support\OnlineChannelAvailability::isOpen('website')) {
            throw ValidationException::withMessages(['items' => \Modules\Setting\Support\OnlineChannelAvailability::CLOSED_MESSAGE]);
        }

        if ($data['payment'] === 'cod' && ! $settings->cod_enabled) {
            throw ValidationException::withMessages(['payment' => 'Cash on delivery is not available right now. Please pay by UPI.']);
        }

        // Prices come from the menu on the server, never from the browser.
        $menu = collect($this->bot->orderableItems($branchId))->keyBy('product_id');
        $subtotal = 0.0;
        foreach ($data['items'] as $line) {
            if (! $menu->has($line['product_id'])) {
                throw ValidationException::withMessages(['items' => 'One of the items is not available right now.']);
            }
            $subtotal += $menu[$line['product_id']]['price'] * $line['qty'];
        }
        if ($subtotal < (float) $settings->min_order) {
            throw ValidationException::withMessages(['items' => 'Minimum order is '.number_format((float) $settings->min_order, 2).'.']);
        }

        $isTakeaway = ($data['fulfilment'] ?? 'delivery') === 'takeaway';
        $fee = $isTakeaway
            ? ['deliverable' => true, 'fee' => 0.0, 'distance_km' => null, 'area' => null, 'reason' => null]
            : $this->fees->quote($branchId, $this->num($data['lat'] ?? null), $this->num($data['lng'] ?? null), $data['pincode'] ?? null);
        if (! $fee['deliverable']) {
            throw ValidationException::withMessages(['address' => $fee['reason'] ?? 'We cannot deliver to this address.']);
        }

        $menuId = (int) DB::table('menus')->where('branch_id', $branchId)->orderBy('id')->value('id');
        if ($menuId === 0) {
            throw ValidationException::withMessages(['items' => 'The menu is not available right now.']);
        }

        try {
            $spin = $this->spinBenefits($data, $branchId, array_map(fn ($l) => ['product_id' => (int) $l['product_id'], 'qty' => (int) $l['qty']], $data['items']));
            $result = $this->orders->place(
                branchId: $branchId,
                menuId: $menuId,
                type: 'takeaway',
                items: $spin['items'],
                source: 'website',
                sendToKitchen: false,
                voucherCode: $spin['voucher'],
            );
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['items' => $e->getMessage()]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::warning('Website order failed.', ['branch_id' => $branchId, 'error' => $e->getMessage()]);
            throw ValidationException::withMessages(['items' => 'We could not place the order. Please try again.']);
        }

        $orderId = (int) $result['id'];
        if ($spin['free'] !== null) {
            DB::table('vouchers')->where('code', $spin['free'])->increment('used');
        }
        $order = DB::table('orders')->where('id', $orderId)->first(['reference_no', 'total']);
        $total = (float) ($order->total ?? $subtotal);
        $grand = round($total + $fee['fee'], 2);
        $isCod = $data['payment'] === 'cod';

        // The phone is kept on the order (as WhatsApp orders do) so takeaway orders can be tracked too.
        // A signed-in website customer earns points on this order; guests stay anonymous.
        $customerId = app(\Modules\Delivery\Services\WebsiteCustomerService::class)->signedInCustomerId();
        DB::table('orders')->where('id', $orderId)->update(['notify_whatsapp' => $phone, 'customer_id' => $customerId]);
        if ($customerId && ! $isTakeaway && ! empty($data['save_address'])) {
            try {
                app(\Modules\Delivery\Services\WebsiteCustomerService::class)->rememberAddress($customerId, [
                    'address' => $data['address'] ?? '',
                    'landmark' => $data['landmark'] ?? null,
                    'pincode' => $data['pincode'] ?? null,
                    'lat' => $this->num($data['lat'] ?? null),
                    'lng' => $this->num($data['lng'] ?? null),
                ]);
            } catch (Throwable $e) {
                Log::warning('Saving checkout address failed.', ['customer_id' => $customerId, 'error' => $e->getMessage()]);
            }
        }

        if (! $isTakeaway) {
        $opened = $this->deliveries->open([
            'branch_id' => $branchId,
            'order_id' => $orderId,
            'source' => 'online',
            'customer_name' => $data['name'],
            'customer_phone' => $phone,
            'address' => $data['address'],
            'landmark' => $data['landmark'] ?? null,
            'order_total' => $total,
            'delivery_fee' => $fee['fee'],
            'is_cod' => $isCod,
            'latitude' => $isTakeaway ? null : $this->num($data['lat'] ?? null),
            'longitude' => $isTakeaway ? null : $this->num($data['lng'] ?? null),
            'notes' => $fee['distance_km'] !== null ? 'About '.$fee['distance_km'].' km' : ($fee['area'] ? 'Area: '.$fee['area'] : null),
        ], 'website');
        app(DispatchService::class)->broadcast($opened);
        }

        $utrResult = null;
        if (! $isCod) {
            try {
                WhatsAppPayments::awaiting($orderId, $branchId, $phone, $grand);
                if (! empty($data['utr'])) {
                    $ref = WhatsAppPayments::normalizeReference((string) $data['utr']);
                    if ($ref !== null) {
                        WhatsAppPayments::attachReference($branchId, $phone, $ref);
                        $utrResult = 'received';
                    }
                }
            } catch (Throwable $e) {
                Log::error('Website payment record failed.', ['order_id' => $orderId, 'error' => $e->getMessage()]);
            }
        }

        return response()->json([
            'reference' => (string) ($order->reference_no ?? ''),
            'phone' => $phone,
            'total' => $total,
            'fee' => $fee['fee'],
            'grand_total' => $grand,
            'payment' => $data['payment'],
            'fulfilment' => $isTakeaway ? 'takeaway' : 'delivery',
            'reference_saved' => $utrResult === 'received',
            'upi_link' => $isCod ? null : $this->upiLink($grand, (string) ($order->reference_no ?? '')),
        ], 201);
    }

    /** Customer website: spin prize from an earlier order. A percent code, or a ₹0 free-item line. One prize per order. */
    private function spinBenefits(array $data, int $branchId, array $items): array
    {
        $code = trim((string) ($data['spin_code'] ?? ''));
        if ($code === '') {
            return ['items' => $items, 'voucher' => null, 'free' => null];
        }

        $spin = app(\Modules\Order\Services\Kiosk\KioskSpinWheel::class)->find($code);
        if (! $spin || (int) $spin->branch_id !== $branchId) {
            throw ValidationException::withMessages(['spin_code' => 'Your prize code is no longer valid. Continue without it.']);
        }

        if (($spin->meta['reward'] ?? null) === 'free_item') {
            $items[] = [
                'line_id' => 'spin-free',
                'product_id' => (int) $spin->meta['product_id'],
                'qty' => 1,
                'options' => [],
                'free_reward' => $code,
            ];

            return ['items' => $items, 'voucher' => null, 'free' => $code];
        }

        return ['items' => $items, 'voucher' => $code, 'free' => null];
    }

    /** Customer adds the UPI reference after paying. Staff confirm it against the bank. */
    public function reference(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'phone' => ['required', 'string', 'max:16'],
            'utr' => ['required', 'string', 'max:40'],
        ]);
        $ref = WhatsAppPayments::normalizeReference($data['utr']);
        if ($ref === null) {
            throw ValidationException::withMessages(['utr' => 'That does not look like a UPI reference. Check the 12-digit number from your payment app.']);
        }
        $phone = preg_replace('/\D+/', '', $data['phone']);
        $order = WhatsAppPayments::attachReference((int) $data['branch_id'], $phone, $ref);
        if ($order === null) {
            throw ValidationException::withMessages(['phone' => 'No unpaid website order was found for this phone number.']);
        }

        return response()->json(['message' => 'Reference received. We will confirm your payment shortly.', 'reference' => $order]);
    }

    /** Checks a checkout number on WhatsApp (Evolution). on_whatsapp is null when the check is unavailable. */
    public function verifyPhone(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'phone' => ['required', 'string', 'max:16'],
        ]);
        $phone = preg_replace('/\D+/', '', $data['phone']);
        if (strlen($phone) !== 10 || ! preg_match('/^[6-9]/', $phone)) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid 10-digit mobile number.']);
        }

        $onWhatsApp = app(WhatsAppService::class)->forBranch((int) $data['branch_id'])->isOnWhatsApp($phone);

        return response()->json(['phone' => $phone, 'on_whatsapp' => $onWhatsApp]);
    }

    /**
     * Takeaway customers can choose the WhatsApp number for the "order is ready" message.
     * Only the order's current number (proof of ownership) can change it.
     */
    public function notify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'reference' => ['required', 'string', 'max:40'],
            'phone' => ['required', 'string', 'max:16'],
            'whatsapp' => ['required', 'string', 'max:16'],
        ]);
        $current = preg_replace('/\D+/', '', $data['phone']);
        $new = preg_replace('/\D+/', '', $data['whatsapp']);
        if (strlen($new) !== 10 || ! preg_match('/^[6-9]/', $new)) {
            throw ValidationException::withMessages(['whatsapp' => 'Enter a valid 10-digit mobile number.']);
        }

        $updated = DB::table('orders')
            ->where('branch_id', (int) $data['branch_id'])
            ->where('reference_no', $data['reference'])
            ->where('source', 'website')
            ->where('notify_whatsapp', $current)
            ->update(['notify_whatsapp' => $new]);
        if ($updated === 0) {
            throw ValidationException::withMessages(['reference' => 'We could not find that order. Please refresh and try again.']);
        }

        return response()->json(['message' => 'We will send the WhatsApp message to '.$new.'.', 'phone' => $new]);
    }

    public function status(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ref' => ['required', 'string', 'max:40'],
            'phone' => ['required', 'string', 'max:16'],
        ]);
        $phone = preg_replace('/\D+/', '', $data['phone']);
        $order = DB::table('orders')
            ->leftJoin('deliveries as d', 'd.order_id', '=', 'orders.id')
            ->where('orders.reference_no', $data['ref'])
            ->where(fn ($q) => $q->where('orders.notify_whatsapp', $phone)->orWhere('d.customer_phone', $phone))
            ->first(['orders.reference_no', 'orders.status as order_status', 'orders.payment_status', 'd.status as delivery_status', 'd.is_cod']);
        if (! $order) {
            return response()->json(['message' => 'Order not found. Check the reference and phone number.'], 404);
        }

        $label = $order->delivery_status
            ? $this->label($order->delivery_status)
            : ($order->order_status === 'served' ? 'Ready. Thank you, see you soon!' : 'Received. We are preparing your order.');

        return response()->json([
            'reference' => $order->reference_no,
            'status' => $order->delivery_status ?? $order->order_status,
            'payment_status' => $order->payment_status,
            'paid' => $order->payment_status === 'paid',
            'cod' => (bool) $order->is_cod,
            'label' => $label,
        ]);
    }

    private function label(string $status): string
    {
        return match ($status) {
            Delivery::PENDING => 'Received. Confirming your order.',
            Delivery::ASSIGNED => 'Rider assigned. Preparing for pickup.',
            Delivery::PICKED_UP => 'On the way to you.',
            Delivery::DELIVERED => 'Delivered. Enjoy your meal!',
            default => 'Order cancelled.',
        };
    }

    private function upiLink(float $amount, string $note): ?string
    {
        $upi = (string) setting('upi_id', '');
        if ($upi === '') {
            return null;
        }
        $name = (string) (setting('upi_payee_name') ?: 'Thayar');

        return 'upi://pay?'.http_build_query([
            'pa' => $upi, 'pn' => $name, 'am' => number_format($amount, 2, '.', ''), 'cu' => 'INR', 'tn' => $note,
        ]);
    }

    /**
     * Categories shown in the sidebar (same as the kiosk), and each item's category ids so the menu can
     * filter by category. Only active categories that contain an orderable item are listed.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array{id: int, name: string}>
     */
    private function categoriesFor(array &$items): array
    {
        $ids = array_map(fn ($item) => (int) $item['product_id'], $items);
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('product_categories as pc')
            ->join('categories as c', 'c.id', '=', 'pc.category_id')
            ->whereIn('pc.product_id', $ids)
            ->where('c.is_active', 1)
            ->orderBy('c.order')
            ->get(['pc.product_id', 'c.id', 'c.name']);

        $byProduct = [];
        $categories = [];
        foreach ($rows as $row) {
            $byProduct[(int) $row->product_id][] = (int) $row->id;
            $categories[(int) $row->id] ??= ['id' => (int) $row->id, 'name' => $this->text($row->name)];
        }

        foreach ($items as &$item) {
            $item['category_ids'] = array_values(array_unique($byProduct[(int) $item['product_id']] ?? []));
        }
        unset($item);

        return array_values($categories);
    }

    /** Translatable name stored as JSON; English first, like the kiosk. */
    private function text(mixed $json): string
    {
        $decoded = is_string($json) ? json_decode($json, true) : $json;
        if (is_array($decoded)) {
            return (string) ($decoded['en'] ?? reset($decoded) ?? '');
        }

        return (string) $json;
    }

    /** Menu items with a photo URL when one exists (the optimized kiosk thumbnail). */
    private function menuWithImages(int $branchId): array
    {
        return array_map(function (array $item) {
            $file = storage_path('app/public/kiosk-thumbs/'.$item['product_id'].'.webp');
            $item['image'] = is_file($file) ? '/storage/kiosk-thumbs/'.$item['product_id'].'.webp' : null;

            return $item;
        }, $this->bot->orderableItems($branchId));
    }

    private function num(mixed $v): ?float
    {
        return $v === null || $v === '' ? null : (float) $v;
    }

    private function branchName(?object $branch): string
    {
        $name = json_decode((string) ($branch->name ?? ''), true);

        return is_array($name) ? (string) ($name['en'] ?? reset($name)) : ((string) ($branch->name ?? 'Thayar'));
    }

    private function branchId(Request $request): int
    {
        $requested = (int) $request->query('branch_id', 0);
        if ($requested > 0 && DB::table('branches')->where('id', $requested)->exists()) {
            return $requested;
        }

        return (int) DB::table('branches')->orderBy('id')->value('id');
    }
}
