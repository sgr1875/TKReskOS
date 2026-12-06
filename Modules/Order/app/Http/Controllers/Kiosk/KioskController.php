<?php

namespace Modules\Order\Http\Controllers\Kiosk;

use DomainException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Http\Controllers\Controller;
use Modules\Order\Models\Order;
use Modules\Order\Services\Kiosk\KioskOrderService;
use Modules\Order\Services\Kiosk\KioskPaymentSimulator;
use Modules\Order\Services\Kiosk\KioskUnlock;
use Modules\Order\Support\KioskHours;
use Modules\Setting\Models\Setting;

/**
 * Public kiosk screen. No customer login; the staff PIN unlocks it for the browser session.
 */
class KioskController extends Controller
{
    private const SESSION_KEY = 'kiosk.unlocked';

    // Epoch the staff unlock was made in. Turning urgent opening off bumps the epoch, which locks every kiosk screen.
    private const EPOCH_KEY = 'kiosk.lock_epoch';

    /** Option types the kiosk can ask for. Text/date/time options are optional and not offered. */
    private const CHOICE_TYPES = ['select', 'radio', 'multiple_select', 'checkbox'];

    public function __construct(
        private KioskUnlock $unlock,
        private KioskOrderService $orders,
        private KioskPaymentSimulator $payments,
    ) {}

    public function show(Request $request): \Illuminate\View\View
    {
        return view()->file(base_path('Modules/Order/resources/views/kiosk.blade.php'), [
            'hours' => $this->kioskHours(),
            'unlocked' => $this->isUnlocked($request),
            'paymentReady' => $this->payments->ready(),
            'upiQr' => $this->payments->upiQrEnabled() && ! $this->payments->enabled(),
            'upiId' => (string) Setting::get('upi_id', ''),
            'payeeName' => (string) (Setting::get('upi_payee_name', '') ?: 'Restaurant'),
        ]);
    }

    public function menu(): JsonResponse
    {
        $this->ensureOpen();
        $branchId = $this->branchId();

        $menus = DB::table('menus')->where('branch_id', $branchId)->orderBy('id')->get(['id', 'name']);
        $menuIds = $menus->pluck('id')->all();

        // Kiosk display order set in Settings > Kiosk config; unlisted categories follow in admin order.
        $savedOrder = array_flip(array_map('intval', (array) setting('kiosk_category_order', [])));
        $categories = DB::table('categories')
            ->whereIn('menu_id', $menuIds)->where('is_active', 1)
            ->orderBy('order')->get(['id', 'name', 'menu_id', 'order'])
            ->sortBy(fn ($c) => $savedOrder[(int) $c->id] ?? (100000 + (int) $c->order))
            ->map(fn ($c) => ['id' => (int) $c->id, 'menu_id' => (int) $c->menu_id, 'name' => $this->text($c->name)])
            ->values();

        // One row per product: its active categories are collected into category_ids.
        $productRows = DB::table('products as p')
            ->join('product_categories as pc', 'pc.product_id', '=', 'p.id')
            ->join('categories as c', 'c.id', '=', 'pc.category_id')
            ->whereIn('p.menu_id', $menuIds)->where('p.is_active', 1)->where('p.is_for_sale', 1)->where('c.is_active', 1)
            ->orderBy('p.id')
            ->get(['p.id', 'p.name', 'p.price', 'p.menu_id', 'p.dine_in_available', 'p.takeaway_available', 'pc.category_id']);

        $products = [];
        foreach ($productRows->groupBy('id') as $id => $rows) {
            $first = $rows->first();
            $products[(int) $id] = [
                'id' => (int) $id,
                'menu_id' => (int) $first->menu_id,
                'name' => $this->text($first->name),
                'price' => (float) $first->price,
                'dine_in' => (bool) $first->dine_in_available,
                'takeaway' => (bool) $first->takeaway_available,
                'category_ids' => $rows->pluck('category_id')->map(fn ($v) => (int) $v)->values()->all(),
                'options' => [],
            ];
        }

        // Serving windows and packing charge per product. No windows = served all day.
        $tz = (string) (DB::table('branches')->where('id', $branchId)->value('timezone') ?: 'UTC');
        $now = \Carbon\CarbonImmutable::now($tz);
        $windows = \Modules\Product\Support\ServingWindow::windowsFor(array_keys($products));
        $packingByProduct = DB::table('products')->whereIn('id', array_keys($products))->pluck('packing_charge', 'id');
        foreach ($products as $id => &$p) {
            $w = $windows[$id] ?? [];
            $p['serving_now'] = \Modules\Product\Support\ServingWindow::isServingAt($w, $now);
            $p['serving_text'] = \Modules\Product\Support\ServingWindow::describe($w);
            $p['serving_from'] = \Modules\Product\Support\ServingWindow::nextStart($w, $now);
            $p['packing'] = filter_var(setting('packing_enabled', true), FILTER_VALIDATE_BOOLEAN) ? (float) ($packingByProduct[$id] ?? 0) : 0.0;
        }
        unset($p);

        // Thumbnails from the media tables; served from /storage/<path>.
        $thumbs = DB::table('model_files as mf')
            ->join('media as m', 'm.id', '=', 'mf.media_id')
            ->where('mf.model_type', \Modules\Product\Models\Product::class)
            ->where('mf.zone', 'thumbnail')
            ->whereIn('mf.model_id', array_keys($products))
            ->get(['mf.model_id', 'm.path']);
        foreach ($thumbs as $t) {
            if (isset($products[(int) $t->model_id])) {
                // Prefer the optimized kiosk thumbnail (kiosk-thumbs/<id>.webp) when it is not older than the source.
                $source = ltrim($t->path, '/');
                $optimized = 'kiosk-thumbs/'.(int) $t->model_id.'.webp';
                $sourceFile = storage_path('app/public/'.$source);
                $optimizedFile = storage_path('app/public/'.$optimized);
                $useOptimized = is_file($optimizedFile) && is_file($sourceFile) && filemtime($optimizedFile) >= filemtime($sourceFile);
                $products[(int) $t->model_id]['image'] = '/storage/'.($useOptimized ? $optimized : $source);
            }
        }

        // Attach choice options (select/radio/checkbox) with their values to each product.
        $optionRows = DB::table('product_options as po')
            ->join('options as o', 'o.id', '=', 'po.option_id')
            ->whereIn('po.product_id', array_keys($products))
            ->whereIn('o.type', self::CHOICE_TYPES)
            ->whereNull('o.deleted_at')
            ->orderBy('o.order')
            ->get(['po.product_id', 'o.id', 'o.name', 'o.type', 'o.is_required']);

        $valuesByOption = DB::table('option_values')
            ->whereIn('option_id', $optionRows->pluck('id')->unique()->all())
            ->orderBy('order')->get(['id', 'option_id', 'label', 'price'])
            ->groupBy('option_id');

        foreach ($optionRows as $row) {
            $values = ($valuesByOption[$row->id] ?? collect())->map(fn ($v) => [
                'id' => (int) $v->id,
                'label' => $this->text($v->label),
                'price' => (float) $v->price,
            ])->values()->all();

            if ($values === []) {
                continue;
            }

            $products[(int) $row->product_id]['options'][] = [
                'id' => (int) $row->id,
                'name' => $this->text($row->name),
                'multi' => in_array($row->type, ['multiple_select', 'checkbox'], true),
                'required' => (bool) $row->is_required,
                'values' => $values,
            ];
        }

        return response()->json([
            'branch_id' => $branchId,
            'menus' => $menus->map(fn ($m) => ['id' => (int) $m->id, 'name' => $this->text($m->name)])->values(),
            'categories' => $categories,
            'products' => $this->orderedProducts($products),
        ]);
    }

    public function unlock(Request $request): JsonResponse
    {
        $this->ensureOpen();
        $data = $request->validate(['pin' => ['required', 'string', 'max:10']]);

        try {
            $this->unlock->unlock($this->branchId(), $data['pin']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $request->session()->put(self::SESSION_KEY, true);
        $request->session()->put(self::EPOCH_KEY, (string) setting('kiosk_lock_epoch', ''));

        return response()->json(['unlocked' => true]);
    }

    public function lock(Request $request): JsonResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return response()->json(['unlocked' => false]);
    }

    /**
     * Welcome-back check while the customer types their WhatsApp number. Returns only a masked name
     * (e.g. "R*** K.") for an existing customer, never the phone number or full name.
     */
    public function customerLookup(Request $request): JsonResponse
    {
        $this->guard($request);

        $digits = preg_replace('/\D+/', '', (string) $request->input('whatsapp', '')) ?? '';
        if (strlen($digits) < 10) {
            return response()->json(['found' => false]);
        }

        $name = DB::table('users')
            ->whereNull('deleted_at')
            ->whereRaw("REPLACE(REPLACE(REPLACE(phone, '+', ''), ' ', ''), '-', '') LIKE ?", ['%'.substr($digits, -10)])
            ->value('name');

        if (! $name || trim((string) $name) === '') {
            return response()->json(['found' => false]);
        }

        return response()->json(['found' => true, 'name' => $this->maskName((string) $name)]);
    }

    private function maskName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $first = mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1));
        if (count($parts) > 1) {
            return $first.'*** '.mb_strtoupper(mb_substr(end($parts), 0, 1)).'.';
        }

        return $first.'***';
    }

    public function quote(Request $request): JsonResponse
    {
        $this->guard($request);
        $data = $this->validatedOrder($request);

        try {
            $benefits = $this->benefits($request, $data);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($benefits['summary']);
    }

    public function order(Request $request): JsonResponse
    {
        $this->ensureOpen();
        $this->guard($request);
        $data = $this->validatedOrder($request);

        if (! $this->payments->ready()) {
            return response()->json([
                'message' => 'UPI payment is not set up. Set the UPI ID in Settings → UPI payments.',
            ], 503);
        }

        // QR path: validate the UTR before placing, so a typo never leaves an unpaid order behind.
        $useQr = ! $this->payments->enabled();
        $utr = preg_replace('/[^A-Za-z0-9]/', '', (string) $request->input('utr', ''));
        if ($useQr && ! preg_match('/^[A-Za-z0-9]{6,30}$/', $utr)) {
            return response()->json([
                'message' => 'Enter the UPI transaction ID (UTR) from the customer\'s app, 6 to 30 letters or digits.',
            ], 422);
        }

        $whatsapp = null;
        $award = null;
        try {
            $benefits = $this->benefits($request, $data);
            if (($benefits['summary']['applied']['source'] ?? null) === 'award') {
                $award = [
                    'code' => $benefits['summary']['applied']['code'],
                    'discount' => (float) ($benefits['summary']['discount'] ?? 0),
                ];
            }
            $whatsapp = $this->whatsappNumber($request, $data['type']);
            $result = $this->orders->place(
                $this->branchId(),
                $data['menu_id'],
                $data['type'],
                $benefits['items'],
                null,
                false,
                $benefits['customer_id'],
                $benefits['voucher_code'],
            );
            $order = Order::withoutGlobalScopes()->findOrFail((int) ($result['id'] ?? 0));
            if (! empty($benefits['free_reward'])) {
                DB::table('vouchers')->where('code', $benefits['free_reward'])->increment('used');
            }

            if ($whatsapp !== null) {
                DB::table('orders')->where('id', $order->id)->update(['notify_whatsapp' => $whatsapp]);
            }

            $session = $this->sessionRow();
            if ($useQr) {
                $this->payments->markPaidByUpiQr($order, (int) $session->pos_register_id, (int) $session->id, $utr);
            } else {
                $this->payments->markPaid($order, (int) $session->pos_register_id, (int) $session->id);
            }
            $this->orders->fire($order->id);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'order_id' => $order->id,
            'order_number' => $order->reference_no,
            'status' => 'paid',
            'receipt' => \Modules\Order\Services\Kiosk\KioskReceipt::build((int) $order->id),
            'receipt_pdf' => $this->receiptPdf($order),
            'award' => $award,
        ], 201);
    }

    /**
     * Base64 PDF of the paid order's invoice, rendered with the template chosen in Kiosk settings.
     * Null when no template is chosen or the invoice is missing. A render failure never fails the payment.
     */
    private function receiptPdf(\Modules\Order\Models\Order $order): ?string
    {
        $templateId = (int) setting('kiosk_receipt_template_id', 0);
        if ($templateId === 0) {
            return null;
        }

        try {
            $invoice = $order->getInvoice();
            $template = \Modules\Invoice\Models\InvoiceTemplate::query()->find($templateId);
            if (! $invoice || ! $template) {
                return null;
            }

            return base64_encode(app(\Modules\Invoice\Services\InvoicePDF\InvoicePDFServiceInterface::class)
                ->renderWithTemplateFor($invoice, $template));
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Token the kiosk screen polls. It changes when urgent opening is switched, so open screens reload.
     */
    public function refreshToken(): JsonResponse
    {
        return response()->json(['token' => (string) setting('kiosk_refresh_token', '')]);
    }

    /**
     * Refuses service outside the kiosk's opening hours. The page itself also shows the closed screen.
     */
    private function ensureOpen(): void
    {
        $hours = $this->kioskHours();
        if (! $hours['open']) {
            throw new HttpResponseException(response()->json(['message' => $hours['message'] ?? 'Kiosk is closed.', 'closed' => true, 'hours' => $hours], 403));
        }
    }

    /**
     * Opening-hours state, overridden by a temporary close switched on by staff.
     *
     * @return array{open: bool, opens_at: ?string, closes_at: ?string, now: string, timezone: string, temp_closed: bool, reason: ?string, message: ?string}
     */
    private function kioskHours(): array
    {
        $timezone = (string) (DB::table('branches')->where('id', $this->branchId())->value('timezone') ?: config('app.timezone'));

        if ((bool) setting('kiosk_emergency_open', config('kiosk.emergency_open', false))) {
            return KioskHours::status(null, $timezone) + ['temp_closed' => false, 'reason' => null, 'message' => null, 'emergency_open' => true];
        }

        $hours = setting('kiosk_hours');
        $status = KioskHours::status(is_array($hours) ? $hours : null, $timezone) + ['temp_closed' => false, 'reason' => null, 'message' => null];

        $temp = setting('kiosk_temp_close');
        if (is_array($temp) && ! empty($temp['active'])) {
            return array_merge($status, [
                'open' => false,
                'opens_at' => null,
                'closes_at' => null,
                'temp_closed' => true,
                'reason' => (string) ($temp['reason'] ?? ''),
                'message' => (string) config('kiosk.temp_close_message'),
            ]);
        }

        return $status;
    }

    private function guard(Request $request): void
    {
        abort_unless($this->isUnlocked($request), 403, 'Kiosk is locked.');
    }

    /** Unlocked by staff PIN in the current lock epoch. A later epoch (urgent opening switched off) means locked. */
    private function isUnlocked(Request $request): bool
    {
        return (bool) $request->session()->get(self::SESSION_KEY)
            && (string) $request->session()->get(self::EPOCH_KEY) === (string) setting('kiosk_lock_epoch', '');
    }

    /**
     * @return array{menu_id: int, type: string, items: list<array{product_id: int, qty: int, options: array}>}
     */
    private function validatedOrder(Request $request): array
    {
        $data = $request->validate([
            'menu_id' => ['required', 'integer'],
            'type' => ['required', 'in:dine_in,takeaway'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.options' => ['nullable', 'array'],
        ]);

        // Refuse items that are not sold for this order type (per-product dine-in / takeaway flags).
        $column = $data['type'] === 'dine_in' ? 'dine_in_available' : 'takeaway_available';
        $ids = array_map(fn ($i) => (int) $i['product_id'], $data['items']);
        $blocked = DB::table('products')->whereIn('id', $ids)
            ->where(fn ($q) => $q->where($column, 0)->orWhere('is_for_sale', 0))
            ->pluck('id')->all();
        if ($blocked !== []) {
            throw ValidationException::withMessages([
                'items' => [$data['type'] === 'dine_in'
                    ? 'Some items are not available for dine-in. Please remove them.'
                    : 'Some items are not available for takeaway. Please remove them.'],
            ]);
        }

        return $data;
    }


    /**
     * Optional WhatsApp number for a takeaway ready alert. Blank is allowed; anything else must be a
     * full number with country code. Returns digits only, or null when not given.
     */
    private function whatsappNumber(Request $request, string $type): ?string
    {
        if ($type !== 'takeaway') {
            return null;
        }

        return $this->whatsappDigits($request);
    }

    /** WhatsApp number from the kiosk (any order type), digits with country code, or null when left blank. */
    private function whatsappDigits(Request $request): ?string
    {
        $raw = trim((string) $request->input('whatsapp', ''));
        if ($raw === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        // A 10-digit mobile number gets the kiosk's country code (Settings > Kiosk) added.
        if (strlen($digits) === 10) {
            $code = preg_replace('/\D+/', '', (string) setting('kiosk_whatsapp_country_code', '91')) ?: '91';
            $digits = $code.$digits;
        }

        if (strlen($digits) < 8 || strlen($digits) > 15) {
            throw new DomainException('Enter the WhatsApp number with country code, or leave it blank.');
        }

        return $digits;
    }

    private function branchId(): int
    {
        $id = DB::table('branches')->where('is_main', 1)->where('is_active', 1)->value('id');
        if (! $id) {
            throw new DomainException('No active main branch for the kiosk.');
        }

        return (int) $id;
    }

    private function sessionRow(): object
    {
        $row = DB::table('pos_sessions')
            ->where('branch_id', $this->branchId())->where('status', 'open')
            ->orderByDesc('id')->first();
        if (! $row) {
            throw new DomainException('The kiosk session is not open. Unlock the kiosk again.');
        }

        return $row;
    }

    private function text(mixed $json): string
    {
        $decoded = is_string($json) ? json_decode($json, true) : $json;
        if (is_array($decoded)) {
            return (string) ($decoded['en'] ?? reset($decoded) ?? '');
        }

        return (string) $json;
    }

    /**
     * Prices the order with the optional coupon code, the surprise-wheel prize, or the frequent-customer award.
     * Only one discount per order: a coupon or spin prize blocks the award and the other one.
     * The WhatsApp number (any order type) identifies the customer; the customer is saved if new.
     *
     * @return array{customer_id: ?int, voucher_code: ?string, items: array, free_reward: ?string, summary: array<string, mixed>}
     */
    private function benefits(Request $request, array $data): array
    {
        $branchId = $this->branchId();
        $customerId = null;
        $digits = $this->whatsappDigits($request);
        if ($digits !== null) {
            try {
                $customerId = app(\Modules\Order\Services\WhatsApp\WhatsAppCustomerSync::class)->sync($digits, 'kiosk')['customer_id'];
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $items = $data['items'];
        $plain = $this->orders->quote($branchId, $data['menu_id'], $data['type'], $items, $customerId);
        $before = $this->total($plain);
        // Above the spin threshold (items subtotal, before packing and delivery) the wheel replaces the frequent award.
        $subtotal = $this->subtotalOf($plain);
        $spinBill = $subtotal !== null && $subtotal > \Modules\Order\Services\Kiosk\KioskSpinWheel::THRESHOLD;

        $typed = trim((string) $request->input('voucher_code', ''));
        $spinCode = trim((string) $request->input('spin_code', ''));
        $code = null;
        $source = null;
        $freeReward = null;
        $prizeLabel = null;
        $discount = null;
        $freeItems = [];
        $quote = $plain;

        if ($spinCode !== '') {
            if ($typed !== '') {
                throw new DomainException('Only one discount per order. Remove the coupon code or the surprise prize.');
            }
            $spin = app(\Modules\Order\Services\Kiosk\KioskSpinWheel::class)->find($spinCode);
            if (! $spin) {
                throw new DomainException('Your surprise prize is no longer valid. Continue without it.');
            }
            $prizeLabel = (string) ($spin->meta['prize'] ?? 'Surprise prize');
            if (($spin->meta['reward'] ?? null) === 'free_item') {
                $productId = (int) $spin->meta['product_id'];
                $items[] = [
                    'line_id' => 'spin-free',
                    'product_id' => $productId,
                    'qty' => 1,
                    'options' => [],
                    'free_reward' => $spinCode,
                ];
                try {
                    $quote = $this->orders->quote($branchId, $data['menu_id'], $data['type'], $items, $customerId);
                } catch (\Throwable $e) {
                    report($e);
                    throw new DomainException('That free item is not available right now. Continue without it.');
                }
                $freeReward = $spinCode;
                $source = 'spin_item';
                // The free item stays on the bill at ₹0 as its own line. No discount is taken off the price.
                $discount = 0.0;
                $freeItems = [['name' => $this->productName($productId), 'prize' => $prizeLabel]];
            } else {
                try {
                    $quote = $this->orders->quote($branchId, $data['menu_id'], $data['type'], $items, $customerId, $spinCode);
                } catch (\Throwable $e) {
                    report($e);
                    throw new DomainException('Your surprise prize cannot be applied to this order. Continue without it.');
                }
                $code = $spinCode;
                $source = 'spin';
            }
        } elseif ($typed !== '') {
            try {
                $quote = $this->orders->quote($branchId, $data['menu_id'], $data['type'], $items, $customerId, $typed);
            } catch (\Throwable $e) {
                throw new DomainException('This coupon code cannot be applied to this order.');
            }
            $code = $typed;
            $source = 'coupon';
        } elseif (! $spinBill) {
            $award = $customerId ? app(\Modules\Order\Services\Kiosk\KioskFrequentAward::class)->codeFor($customerId, $branchId, (float) $before) : null;
            if ($award) {
                try {
                    $quote = $this->orders->quote($branchId, $data['menu_id'], $data['type'], $items, $customerId, $award);
                    $code = $award;
                    $source = 'award';
                } catch (\Throwable $e) {
                    report($e);
                    $quote = $plain;
                }
            }
        }

        $after = $this->total($quote);
        if ($discount === null) {
            $discount = ($before !== null && $after !== null) ? round($before - $after, 2) : 0.0;
        }

        $applied = null;
        if ($source !== null) {
            $applied = ['code' => $source === 'spin_item' ? $freeReward : $code, 'source' => $source];
            if ($prizeLabel !== null && str_starts_with($source, 'spin')) {
                $applied['name'] = $prizeLabel;
            }
        }
        $noDiscountYet = $typed === '' && $code === null && $spinCode === '';

        return [
            'customer_id' => $customerId,
            'voucher_code' => $code,
            'items' => $items,
            'free_reward' => $freeReward,
            'summary' => [
                'total' => $after,
                'before' => $before,
                'discount' => $discount,
                'applied' => $applied,
                'customer' => $customerId !== null,
                // Packing exactly as the checkout charged it (flat per bill + per product), so the screen matches the invoice.
                'packing' => $this->packing($quote),
                'free_items' => $freeItems,
                'award_hint' => ($customerId !== null && $noDiscountYet)
                    ? app(\Modules\Order\Services\Kiosk\KioskFrequentAward::class)->hint($customerId, $before)
                    : null,
                'spin_eligible' => $noDiscountYet && $spinBill,
            ],
        ];
    }

    /** Product name in English (menu names are stored as translations). */
    private function productName(int $productId): string
    {
        $raw = (string) DB::table('products')->where('id', $productId)->value('name');
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? (string) ($decoded['en'] ?? reset($decoded) ?? '') : $raw;
    }

    /** Items value from a quote: the bill total without packing, delivery and other charges (tax included, as on the menu). */
    private function subtotalOf(array $quote): ?float
    {
        $total = $this->total($quote);
        if ($total === null) {
            return null;
        }
        $charges = (array) data_get($quote, 'pricing.charges', data_get($quote, 'body.pricing.charges', []));
        $charged = 0.0;
        foreach ($charges as $charge) {
            $amount = $charge['amount']['amount'] ?? $charge['amount'] ?? 0;
            $charged += is_numeric($amount) ? (float) $amount : 0.0;
        }

        return round($total - $charged, 2);
    }

    /** Surprise wheel: one spin per order session, only above the threshold and when no other discount applies. */
    public function spin(Request $request): JsonResponse
    {
        $this->guard($request);
        $data = $this->validatedOrder($request);

        $sessionKey = (string) $request->input('spin_session', '');
        if (! preg_match('/^[A-Za-z0-9-]{8,64}$/', $sessionKey)) {
            return response()->json(['message' => 'The surprise wheel could not start. Refresh the page and try again.'], 422);
        }

        try {
            $benefits = $this->benefits($request, $data);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        if (! ($benefits['summary']['spin_eligible'] ?? false)) {
            return response()->json([
                'message' => 'The surprise wheel opens for orders above ₹'.number_format(\Modules\Order\Services\Kiosk\KioskSpinWheel::THRESHOLD).' before packing and delivery, with no coupon applied.',
            ], 422);
        }

        if (! Cache::add('kiosk_spin:'.$sessionKey, 1, now()->addHours(6))) {
            return response()->json(['message' => 'You have already spun the wheel for this order.'], 422);
        }
        $prize = app(\Modules\Order\Services\Kiosk\KioskSpinWheel::class)->spin($this->branchId(), $data['menu_id'], $data['type']);
        if ($prize === null) {
            Cache::forget('kiosk_spin:'.$sessionKey);

            return response()->json(['message' => 'No surprise prizes are available right now.'], 422);
        }

        return response()->json([
            'index' => $prize['index'],
            'label' => $prize['label'],
            'code' => $prize['code'],
            'segments' => \Modules\Order\Services\Kiosk\KioskSpinWheel::segments(),
        ]);
    }

    private function packing(array $quote): ?float
    {
        $charges = data_get($quote, 'pricing.charges', data_get($quote, 'body.pricing.charges', []));
        foreach ((array) $charges as $charge) {
            if (($charge['code'] ?? null) === 'packing') {
                $amount = $charge['amount']['amount'] ?? $charge['amount'] ?? null;

                return is_numeric($amount) ? round((float) $amount, 2) : null;
            }
        }

        return 0.0;
    }

    private function total(array $quote): ?float
    {
        $amount = data_get($quote, 'pricing.total.amount', data_get($quote, 'body.pricing.total.amount'));

        return is_numeric($amount) ? round((float) $amount, 2) : null;
    }

    /**
     * Products in the kiosk sequence set in Settings > Kiosk. Products not in the saved list keep their admin order after the listed ones.
     */
    private function orderedProducts(array $products): array
    {
        $saved = array_flip(array_map('intval', (array) setting('kiosk_product_order', [])));

        return collect(array_values($products))
            ->sortBy(fn (array $p, int $k) => $saved[$p['id']] ?? (100000 + $k))
            ->values()
            ->all();
    }
}
