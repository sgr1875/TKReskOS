<?php

namespace Modules\Order\Services\WhatsApp;

use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Order\Services\Kiosk\KioskOrderService;
use Modules\Product\Support\ServingWindow;
use Modules\Sms\Services\WhatsApp\WhatsAppService;
use Throwable;

/**
 * Guided WhatsApp ordering for takeaway.
 *
 * The customer sends "menu", then item numbers with quantities ("1x2, 3"), then "cart" or "confirm".
 * Only items that are on sale now, available for takeaway and need no options are offered.
 * A confirmed order is placed as a held takeaway order with source "whatsapp". Staff accept it on the
 * WhatsApp queue, which moves it to the kitchen. The customer's number is kept so the existing
 * "ready for pickup" message reaches them. Message texts come from WhatsAppTemplates.
 */
class WhatsAppOrderBot
{
    public const MAX_QTY_PER_LINE = 20;

    public const MAX_LINES = 30;

    public function __construct(private KioskOrderService $orders) {}

    /** Set when the menu text is sent; the webhook then sends the menu card picture after it. */
    private ?array $pendingMenuCard = null;

    /** Set when the "photos" command is used; the webhook then sends one photo per item after the text reply. */
    private ?array $pendingProductPhotos = null;

    /** Set when an order was just placed; the webhook sends the bill QR after the text reply. */
    private ?array $pendingPaymentQr = null;

    /** A location pin sent in the current message: ['lat' => float, 'lng' => float], or null. */
    private ?array $incomingPin = null;

    /**
     * Handles one inbound Evolution webhook event. Returns a short status for the logs.
     *
     * @param  array<string, mixed>  $payload
     */
    public function receiveEvolution(int $branchId, array $payload): string
    {
        $event = strtolower(str_replace('_', '.', (string) ($payload['event'] ?? '')));
        if ($event !== 'messages.upsert') {
            return 'ignored';
        }

        $data = $payload['data'] ?? [];
        $key = $data['key'] ?? [];
        if (! empty($key['fromMe'])) {
            return 'ignored';
        }

        $messageId = (string) ($key['id'] ?? '');
        $jid = (string) ($key['remoteJid'] ?? '');
        $text = $this->messageText($data['message'] ?? []);
        $pin = $this->locationPin($data['message'] ?? []);
        if ($pin !== null && $text === '') {
            $text = '[location pin]';
        }
        if ($messageId === '' || $jid === '' || str_ends_with($jid, '@g.us') || $text === '') {
            return 'ignored';
        }

        $phone = $this->phoneFromJid($jid);
        if ($phone === '') {
            return 'ignored';
        }

        // Idempotency: a redelivered event is answered once only.
        $inserted = DB::table('wa_inbound_messages')->insertOrIgnore([
            'branch_id' => $branchId,
            'message_id' => $messageId,
            'phone' => $phone,
            'body' => mb_substr($text, 0, 500),
            'created_at' => now(),
        ]);
        if ($inserted === 0) {
            return 'duplicate';
        }

        try {
            $this->incomingPin = $pin;
            $reply = $this->handle($branchId, $phone, $text);
        } catch (Throwable $e) {
            Log::error('WhatsApp bot failed to handle a message.', ['branch_id' => $branchId, 'error' => $e->getMessage()]);
            $reply = WhatsAppTemplates::render($branchId, 'system_error');
        } finally {
            $this->incomingPin = null;
        }
        if ($this->pendingMenuCard !== null) {
            // The picture replaces the text list. The text list is the fallback if the picture cannot be sent.
            $sent = WhatsAppMenuCard::send($branchId, $phone, $this->pendingMenuCard);
            $this->pendingMenuCard = null;
            if (! $sent) {
                $this->reply($branchId, $phone, $reply);
            }
        } else {
            $this->reply($branchId, $phone, $reply);
        }

        if ($this->pendingProductPhotos !== null) {
            WhatsAppProductPhotos::send($branchId, $phone, $this->pendingProductPhotos);
            $this->pendingProductPhotos = null;
        }

        if ($this->pendingPaymentQr !== null) {
            WhatsAppPaymentQr::send($branchId, $phone, $this->pendingPaymentQr['reference'], $this->pendingPaymentQr['total']);
            $this->pendingPaymentQr = null;
        }

        return 'replied';
    }

    /**
     * Applies one customer message to their session and returns the reply text.
     */
    public function handle(int $branchId, string $phone, string $text): string
    {
        if ($this->incomingPin !== null) {
            $pin = $this->incomingPin;
            $this->incomingPin = null;

            return $this->savePin($branchId, $phone, $pin);
        }

        $command = mb_strtolower(trim($text));
        // A 12-digit UPI reference is a payment, not an item number, so it is checked before the cart.
        $utr = WhatsAppPayments::normalizeReference($text);

        // While the outlet is closed, nothing new can be started: no menu, no items, no confirm.
        // Cart, cancel and payment references still work so a customer can finish an existing order.
        $startsOrder = in_array($command, ['menu', 'photos', 'hi', 'hello', 'hey', 'start', 'order', 'confirm', 'delivery'], true)
            || ($utr === null && ! in_array($command, ['cart', 'cancel', 'takeaway'], true));
        if ($startsOrder) {
            $status = WhatsAppOutletStatus::for($branchId);
            if (! $status['open']) {
                return WhatsAppTemplates::render($branchId, 'outlet_closed', ['hours' => WhatsAppOutletStatus::hoursLine($status)]);
            }
        }

        return match (true) {
            in_array($command, ['menu', 'hi', 'hello', 'hey', 'start', 'order'], true) => $this->menuMessage($branchId),
            $command === 'photos' => $this->photosMessage($branchId),
            $command === 'cart' => $this->cartMessage($branchId, $phone),
            $command === 'cancel' => $this->cancel($branchId, $phone),
            $command === 'confirm' => $this->confirm($branchId, $phone),
            $command === 'delivery' => $this->startDelivery($branchId, $phone),
            $command === 'takeaway' => $this->switchToTakeaway($branchId, $phone),
            $utr !== null => $this->paymentReference($branchId, $phone, $utr),
            // In delivery mode a message with letters is the address; numbers alone are still item numbers.
            preg_match('/[a-z]/i', $text) === 1 && $this->inDelivery($branchId, $phone) => $this->saveAddress($branchId, $phone, $text),
            default => $this->addItems($branchId, $phone, $text),
        };
    }

    /** The location pin from a WhatsApp location message, or null. */
    private function locationPin(array $message): ?array
    {
        $location = $message['locationMessage'] ?? null;
        if (! is_array($location) || ! is_numeric($location['degreesLatitude'] ?? null) || ! is_numeric($location['degreesLongitude'] ?? null)) {
            return null;
        }

        return ['lat' => (float) $location['degreesLatitude'], 'lng' => (float) $location['degreesLongitude']];
    }

    private function startDelivery(int $branchId, string $phone): string
    {
        if ($this->cart($branchId, $phone) === []) {
            return WhatsAppTemplates::render($branchId, 'cart_empty');
        }
        $this->setSession($branchId, $phone, ['fulfilment' => 'delivery']);

        return "Delivery selected. Send your delivery address (house no, street, area and landmark). You can also share your location pin for an accurate fee. Then reply *confirm* to place the order. Reply *takeaway* to collect it instead.";
    }

    private function switchToTakeaway(int $branchId, string $phone): string
    {
        $this->setSession($branchId, $phone, ['fulfilment' => null, 'address' => null, 'landmark' => null, 'lat' => null, 'lng' => null]);

        return "Takeaway selected. Add items or reply *confirm* to place your takeaway order.";
    }

    private function saveAddress(int $branchId, string $phone, string $text): string
    {
        $this->setSession($branchId, $phone, ['address' => mb_substr(trim($text), 0, 500)]);

        return "Address saved. Share your location pin if you can (optional, for an accurate fee), or reply *confirm* to place your delivery order.";
    }

    private function savePin(int $branchId, string $phone, array $pin): string
    {
        $this->setSession($branchId, $phone, ['lat' => round($pin['lat'], 7), 'lng' => round($pin['lng'], 7)]);

        return $this->inDelivery($branchId, $phone)
            ? "Location pin saved. Reply *confirm* to place your delivery order."
            : "Location pin saved. Reply *delivery* to have it delivered here, or *confirm* for takeaway.";
    }

    private function paymentReference(int $branchId, string $phone, string $utr): string
    {
        $orderRef = WhatsAppPayments::attachReference($branchId, $phone, $utr);
        if ($orderRef === null) {
            return WhatsAppTemplates::render($branchId, 'payment_no_order');
        }

        return WhatsAppTemplates::render($branchId, 'payment_received', ['reference' => $orderRef, 'utr' => $utr]);
    }

    /**
     * The items a customer can order now, in menu order. Index in this list is the number they send.
     *
     * @return list<array{product_id: int, name: string, price: float}>
     */
    public function orderableItems(int $branchId): array
    {
        $menuId = $this->menuId($branchId);
        if ($menuId === null) {
            return [];
        }

        $withOptions = DB::table('product_options')->distinct()->pluck('product_id')->map(fn ($v) => (int) $v)->all();
        $rows = DB::table('products as p')
            ->join('product_categories as pc', 'pc.product_id', '=', 'p.id')
            ->join('categories as c', 'c.id', '=', 'pc.category_id')
            ->where('p.menu_id', $menuId)->where('p.is_active', 1)->where('p.is_for_sale', 1)->where('p.takeaway_available', 1)
            ->where('c.is_active', 1)
            ->orderBy('p.id')
            ->get(['p.id', 'p.name', 'p.price'])
            ->unique('id');

        $ids = $rows->pluck('id')->map(fn ($v) => (int) $v)->all();
        $windows = ServingWindow::windowsFor($ids);
        $tz = (string) (DB::table('branches')->where('id', $branchId)->value('timezone') ?: 'UTC');
        $now = CarbonImmutable::now($tz);

        $items = [];
        foreach ($rows as $row) {
            $id = (int) $row->id;
            if (in_array($id, $withOptions, true)) {
                continue;
            }
            if (! ServingWindow::isServingAt($windows[$id] ?? [], $now)) {
                continue;
            }
            $items[] = ['product_id' => $id, 'name' => $this->text($row->name), 'price' => (float) $row->price];
        }

        return $items;
    }

    private function menuMessage(int $branchId): string
    {
        $items = $this->orderableItems($branchId);
        if ($items === []) {
            return WhatsAppTemplates::render($branchId, 'none_available');
        }

        $lines = [];
        foreach ($items as $i => $item) {
            $lines[] = ($i + 1).'. '.$item['name'].' - Rs '.number_format($item['price'], 0);
        }

        $this->pendingProductPhotos = $items;

        return WhatsAppTemplates::render($branchId, 'menu', ['lines' => implode("\n", $lines)]);
    }

    private function addItems(int $branchId, string $phone, string $text): string
    {
        if (! \Modules\Setting\Support\OnlineChannelAvailability::isOpen('whatsapp')) {
            return \Modules\Setting\Support\OnlineChannelAvailability::CLOSED_MESSAGE;
        }
        $items = $this->orderableItems($branchId);
        if ($items === []) {
            return WhatsAppTemplates::render($branchId, 'none_available');
        }

        if (! preg_match_all('/(\d+)\s*(?:[x*]\s*(\d+))?/i', $text, $matches, PREG_SET_ORDER)) {
            return WhatsAppTemplates::render($branchId, 'help');
        }

        $cart = $this->cart($branchId, $phone);
        $added = [];
        $problems = [];
        foreach ($matches as $m) {
            $number = (int) $m[1];
            $qty = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 1;
            if ($number < 1 || $number > count($items)) {
                $problems[] = 'Item '.$number.' is not on the menu.';

                continue;
            }
            if ($qty < 1 || $qty > self::MAX_QTY_PER_LINE) {
                $problems[] = 'Quantity for item '.$number.' must be between 1 and '.self::MAX_QTY_PER_LINE.'.';

                continue;
            }
            $item = $items[$number - 1];
            $cart = $this->addLine($cart, $item['product_id'], $qty);
            $added[] = $qty.' x '.$item['name'];
        }

        if (count($cart) > self::MAX_LINES) {
            return WhatsAppTemplates::render($branchId, 'too_many_items', ['max' => self::MAX_LINES]);
        }
        $this->saveCart($branchId, $phone, $cart);

        return WhatsAppTemplates::render($branchId, 'added', [
            'added' => $added === [] ? 'nothing' : implode(', ', $added),
            'problems' => $problems === [] ? '' : implode(' ', $problems)."\n",
        ]);
    }

    private function cartMessage(int $branchId, string $phone): string
    {
        $cart = $this->cart($branchId, $phone);
        if ($cart === []) {
            return WhatsAppTemplates::render($branchId, 'cart_empty');
        }

        $names = $this->namesById($branchId);
        $total = 0.0;
        $lines = [];
        foreach ($cart as $line) {
            $price = $names[$line['product_id']]['price'] ?? 0.0;
            $total += $price * $line['qty'];
            $lines[] = $line['qty'].' x '.($names[$line['product_id']]['name'] ?? 'Item').' - Rs '.number_format($price * $line['qty'], 0);
        }

        return WhatsAppTemplates::render($branchId, 'cart', [
            'lines' => implode("\n", $lines),
            'total' => number_format($total, 0),
        ]);
    }

    private function cancel(int $branchId, string $phone): string
    {
        $this->saveCart($branchId, $phone, []);
        $this->resetDelivery($branchId, $phone);

        return WhatsAppTemplates::render($branchId, 'cancelled');
    }

    private function confirm(int $branchId, string $phone): string
    {
        if (! \Modules\Setting\Support\OnlineChannelAvailability::isOpen('whatsapp')) {
            return \Modules\Setting\Support\OnlineChannelAvailability::CLOSED_MESSAGE;
        }

        if ($this->inDelivery($branchId, $phone)) {
            return $this->confirmDelivery($branchId, $phone);
        }

        $cart = $this->cart($branchId, $phone);
        if ($cart === []) {
            return WhatsAppTemplates::render($branchId, 'cart_empty');
        }

        $menuId = $this->menuId($branchId);
        if ($menuId === null) {
            return WhatsAppTemplates::render($branchId, 'closed');
        }

        try {
            $result = $this->orders->place(
                branchId: $branchId,
                menuId: $menuId,
                type: 'takeaway',
                items: array_map(fn ($l) => ['product_id' => $l['product_id'], 'qty' => $l['qty']], $cart),
                source: 'whatsapp',
                sendToKitchen: false,
            );
        } catch (DomainException $e) {
            // Kitchen closed, item sold out, or the session is not open: show the reason, keep the cart.
            return WhatsAppTemplates::render($branchId, 'placed_failed', ['reason' => $e->getMessage()]);
        } catch (Throwable $e) {
            Log::warning('WhatsApp order failed.', ['branch_id' => $branchId, 'error' => $e->getMessage()]);

            return WhatsAppTemplates::render($branchId, 'placed_error');
        }

        $orderId = (int) $result['id'];
        $order = DB::table('orders')->where('id', $orderId)->first(['reference_no', 'total']);
        // Keeps the number for the "ready for pickup" message the listener sends.
        DB::table('orders')->where('id', $orderId)->update(['notify_whatsapp' => $phone]);
        try {
            WhatsAppPayments::awaiting($orderId, $branchId, $phone, (float) ($order->total ?? 0));
        } catch (Throwable $e) {
            // The order is already placed; a missing payment row must not stop the reply and the QR.
            Log::error('WhatsApp payment record failed.', ['order_id' => $orderId, 'error' => $e->getMessage()]);
        }
        $this->saveCart($branchId, $phone, []);

        $this->pendingPaymentQr = [
            'reference' => (string) ($order->reference_no ?? ''),
            'total' => (float) ($order->total ?? 0),
        ];

        return WhatsAppTemplates::render($branchId, 'placed', [
            'reference' => (string) ($order->reference_no ?? ''),
            'total' => number_format((float) ($order->total ?? 0), 2),
        ]);
    }

    /**
     * Delivery order from the chat. Items are placed as a takeaway-type order, as the website does, then a
     * delivery is opened for the address and offered to every online driver.
     */
    private function confirmDelivery(int $branchId, string $phone): string
    {
        $cart = $this->cart($branchId, $phone);
        if ($cart === []) {
            return WhatsAppTemplates::render($branchId, 'cart_empty');
        }
        $session = $this->session($branchId, $phone);
        $address = trim((string) ($session['address'] ?? ''));
        if ($address === '') {
            return 'Send your delivery address first (house no, street, area and landmark), then reply *confirm*.';
        }
        $lat = isset($session['lat']) ? (float) $session['lat'] : null;
        $lng = isset($session['lng']) ? (float) $session['lng'] : null;

        $names = $this->namesById($branchId);
        $subtotal = 0.0;
        foreach ($cart as $line) {
            if (! isset($names[$line['product_id']])) {
                return WhatsAppTemplates::render($branchId, 'placed_failed', ['reason' => 'One of the items is not available right now. Remove it and try again.']);
            }
            $subtotal += $names[$line['product_id']]['price'] * $line['qty'];
        }

        $settings = \Modules\Delivery\Models\DeliverySetting::forBranch($branchId);
        if ($subtotal < (float) $settings->min_order) {
            return 'Minimum order for delivery is Rs '.number_format((float) $settings->min_order, 0).'. Add more items, or reply *takeaway*.';
        }
        $fee = app(\Modules\Delivery\Services\DeliveryFeeService::class)->quote($branchId, $lat, $lng, null);
        if (! $fee['deliverable']) {
            return 'Sorry, we cannot deliver to this address'.(! empty($fee['reason']) ? ': '.rtrim((string) $fee['reason'], '.') : '').'. Reply *takeaway* to collect your order instead.';
        }

        $menuId = $this->menuId($branchId);
        if ($menuId === null) {
            return WhatsAppTemplates::render($branchId, 'closed');
        }
        try {
            $result = $this->orders->place(
                branchId: $branchId,
                menuId: $menuId,
                type: 'takeaway',
                items: array_map(fn ($l) => ['product_id' => $l['product_id'], 'qty' => $l['qty']], $cart),
                source: 'whatsapp',
                sendToKitchen: false,
            );
        } catch (DomainException $e) {
            return WhatsAppTemplates::render($branchId, 'placed_failed', ['reason' => $e->getMessage()]);
        } catch (Throwable $e) {
            Log::warning('WhatsApp delivery order failed.', ['branch_id' => $branchId, 'error' => $e->getMessage()]);

            return WhatsAppTemplates::render($branchId, 'placed_error');
        }

        $orderId = (int) $result['id'];
        $order = DB::table('orders')->where('id', $orderId)->first(['reference_no', 'total']);
        $total = (float) ($order->total ?? $subtotal);
        $grand = round($total + (float) $fee['fee'], 2);
        // Keeps the number for the status messages the listeners send.
        DB::table('orders')->where('id', $orderId)->update(['notify_whatsapp' => $phone]);

        $customer = app(\Modules\Delivery\Services\WebsiteCustomerService::class)->findCustomer($phone);
        $delivery = app(\Modules\Delivery\Services\DeliveryService::class)->open([
            'branch_id' => $branchId,
            'order_id' => $orderId,
            'source' => 'whatsapp',
            'customer_name' => $customer?->name,
            'customer_phone' => $phone,
            'address' => $address,
            'landmark' => $session['landmark'] ?? null,
            'order_total' => $total,
            'delivery_fee' => (float) $fee['fee'],
            'is_cod' => false,
            'latitude' => $lat,
            'longitude' => $lng,
            'notes' => $fee['distance_km'] !== null ? 'About '.$fee['distance_km'].' km' : ($fee['area'] ? 'Area: '.$fee['area'] : null),
        ], 'whatsapp');
        app(\Modules\Delivery\Services\DispatchService::class)->broadcast($delivery);

        try {
            WhatsAppPayments::awaiting($orderId, $branchId, $phone, $grand);
        } catch (Throwable $e) {
            Log::error('WhatsApp payment record failed.', ['order_id' => $orderId, 'error' => $e->getMessage()]);
        }
        $this->saveCart($branchId, $phone, []);
        $this->resetDelivery($branchId, $phone);

        $reference = (string) ($order->reference_no ?? '');
        $this->pendingPaymentQr = ['reference' => $reference, 'total' => $grand];

        return WhatsAppTemplates::render($branchId, 'placed', [
            'reference' => $reference,
            'total' => number_format($grand, 2),
        ])."\n\nDelivery to: {$address}\nDelivery fee: Rs ".number_format((float) $fee['fee'], 0).'. We are finding a driver for you.';
    }

    /** @return array<string, mixed> The customer's delivery choice and address, or an empty array. */
    private function session(int $branchId, string $phone): array
    {
        $row = DB::table('wa_order_sessions')->where('branch_id', $branchId)->where('phone', $phone)
            ->first(['fulfilment', 'address', 'landmark', 'lat', 'lng']);

        return $row ? (array) $row : [];
    }

    private function inDelivery(int $branchId, string $phone): bool
    {
        return ($this->session($branchId, $phone)['fulfilment'] ?? null) === 'delivery';
    }

    /** @param  array<string, mixed>  $fields */
    private function setSession(int $branchId, string $phone, array $fields): void
    {
        $query = DB::table('wa_order_sessions')->where('branch_id', $branchId)->where('phone', $phone);
        if ($query->exists()) {
            $query->update($fields + ['updated_at' => now()]);

            return;
        }
        DB::table('wa_order_sessions')->insert(
            ['branch_id' => $branchId, 'phone' => $phone, 'cart' => json_encode([]), 'created_at' => now(), 'updated_at' => now()] + $fields,
        );
    }

    private function resetDelivery(int $branchId, string $phone): void
    {
        $this->setSession($branchId, $phone, ['fulfilment' => null, 'address' => null, 'landmark' => null, 'lat' => null, 'lng' => null]);
    }

    /** @return list<array{product_id: int, qty: int}> */
    private function cart(int $branchId, string $phone): array
    {
        $raw = DB::table('wa_order_sessions')->where('branch_id', $branchId)->where('phone', $phone)->value('cart');

        return is_string($raw) ? (json_decode($raw, true) ?: []) : (array) ($raw ?? []);
    }

    /** @param  list<array{product_id: int, qty: int}>  $cart */
    private function saveCart(int $branchId, string $phone, array $cart): void
    {
        DB::table('wa_order_sessions')->upsert(
            [['branch_id' => $branchId, 'phone' => $phone, 'cart' => json_encode(array_values($cart)), 'created_at' => now(), 'updated_at' => now()]],
            ['branch_id', 'phone'],
            ['cart', 'updated_at'],
        );
    }

    /**
     * @param  list<array{product_id: int, qty: int}>  $cart
     * @return list<array{product_id: int, qty: int}>
     */
    private function addLine(array $cart, int $productId, int $qty): array
    {
        foreach ($cart as &$line) {
            if ($line['product_id'] === $productId) {
                $line['qty'] = min(self::MAX_QTY_PER_LINE, $line['qty'] + $qty);

                return $cart;
            }
        }
        $cart[] = ['product_id' => $productId, 'qty' => $qty];

        return $cart;
    }

    /** @return array<int, array{name: string, price: float}> */
    private function namesById(int $branchId): array
    {
        $out = [];
        foreach ($this->orderableItems($branchId) as $item) {
            $out[$item['product_id']] = ['name' => $item['name'], 'price' => $item['price']];
        }

        return $out;
    }

    private function menuId(int $branchId): ?int
    {
        // Prefer an active menu; an inactive menu can have the lowest id and no sellable items.
        $id = DB::table('menus')->where('branch_id', $branchId)->orderByDesc('is_active')->orderBy('id')->value('id');

        return $id ? (int) $id : null;
    }

    /** Tells the customer their unpaid order was cancelled by staff. Failures are logged only. */
    public static function notifyCancelled(int $branchId, string $phone, string $reference): void
    {
        try {
            $text = WhatsAppTemplates::render($branchId, 'order_cancelled', ['reference' => $reference]);
            $whatsapp = app(WhatsAppService::class)->forBranch($branchId);
            if ($whatsapp->enabled()) {
                $whatsapp->sendText($phone, $text);
            }
        } catch (Throwable $e) {
            Log::warning('WhatsApp cancel notice failed.', ['branch_id' => $branchId, 'error' => $e->getMessage()]);
        }
    }

    /** Text reply for "photos". The photos themselves are sent by the webhook after this reply. */
    private function photosMessage(int $branchId): string
    {
        $items = $this->orderableItems($branchId);
        if ($items === []) {
            return WhatsAppTemplates::render($branchId, 'none_available');
        }

        $this->pendingProductPhotos = $items;

        return "Here is our menu with photos, 9 items per picture. Reply with the item numbers to add them to your order (for example 1x2, 3), then \"confirm\".";
    }

    private function reply(int $branchId, string $phone, string $text): void
    {
        try {
            $whatsapp = app(WhatsAppService::class)->forBranch($branchId);
            if ($whatsapp->enabled()) {
                $whatsapp->sendText($phone, $text);
            }
        } catch (Throwable $e) {
            Log::warning('WhatsApp order reply failed.', ['branch_id' => $branchId, 'error' => $e->getMessage()]);
        }
    }

    /** @param  array<string, mixed>  $message */
    private function messageText(array $message): string
    {
        $text = $message['conversation'] ?? ($message['extendedTextMessage']['text'] ?? '');

        return is_string($text) ? trim($text) : '';
    }

    private function phoneFromJid(string $jid): string
    {
        $digits = preg_replace('/\D+/', '', explode('@', $jid)[0]) ?? '';

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : '';
    }

    private function text(mixed $value): string
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;
        if (is_array($decoded)) {
            return (string) ($decoded['en'] ?? (reset($decoded) ?: ''));
        }

        return (string) $value;
    }
}
