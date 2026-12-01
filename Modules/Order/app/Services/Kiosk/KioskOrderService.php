<?php

namespace Modules\Order\Services\Kiosk;

use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Modules\Order\Services\Checkout\PosCheckout;
use Modules\Pos\Enums\PosSubmitAction;
use Modules\Setting\Models\Setting;
use Modules\User\Models\User;

/**
 * Places a kiosk order (dine-in or takeaway) through the same checkout the counter uses.
 *
 * The caller must have verified the staff PIN for this kiosk session.
 */
final class KioskOrderService
{
    public const TYPES = ['dine_in', 'takeaway'];

    public function __construct(
        private KioskUnlock $kiosk,
        private PosCheckout $checkout,
    ) {}

    /**
     * Price the cart through the checkout without saving anything.
     *
     * @param  list<array{product_id: int, qty: int}>  $items
     * @return array<string, mixed> the checkout quote
     */
    public function quote(int $branchId, int $menuId, string $type, array $items, ?int $customerId = null, ?string $voucherCode = null): array
    {
        $session = $this->kiosk->sessionForBranch($branchId);
        [$base] = $this->base($branchId, $menuId, $type, $items, $session, null, false, $customerId, $voucherCode);

        return $this->checkout->quote($base);
    }

    /**
     * @param  list<array{product_id: int, qty: int}>  $items
     * @return array<string, mixed> the checkout result
     */
    public function place(int $branchId, int $menuId, string $type, array $items, ?string $source = null, bool $sendToKitchen = false, ?int $customerId = null, ?string $voucherCode = null): array
    {
        $session = $this->kiosk->sessionForBranch($branchId);
        [$base, $owner] = $this->base($branchId, $menuId, $type, $items, $session, $source, $sendToKitchen, $customerId, $voucherCode);
        Auth::guard()->setUser($owner);

        // The checkout requires a price quote first; submit must present its token for the same items.
        $quote = $this->checkout->quote($base);
        $token = $quote['quote_token'] ?? ($quote['body']['quote_token'] ?? null);
        if (! $token) {
            throw new DomainException('Could not price the order.');
        }

        return $this->checkout->submit($base + [
            'quote_token' => $token,
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    /**
     * @return array<string, int|list<int>>
     */
    private function optionsFor(array $item): array
    {
        $out = [];
        foreach ((array) ($item['options'] ?? []) as $optionId => $value) {
            if (is_array($value)) {
                $out[(string) $optionId] = array_values(array_map('intval', $value));
            } elseif ($value !== null && $value !== '') {
                $out[(string) $optionId] = (int) $value;
            }
        }

        return $out;
    }

    /**
     * Send a paid kiosk order to the kitchen. Called only after payment is confirmed.
     */
    public function fire(int $orderId): void
    {
        app(\Modules\Order\Services\Order\OrderServiceInterface::class)->moveToNextStatus($orderId);
    }

    /**
     * @param  list<array{product_id: int, qty: int}>  $items
     * @param  array{session_id: int, register_id: int}  $session
     * @return array{0: array<string, mixed>, 1: User}
     */
    private function base(int $branchId, int $menuId, string $type, array $items, array $session, ?string $source = null, bool $sendToKitchen = false, ?int $customerId = null, ?string $voucherCode = null): array
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new DomainException('Kiosk orders are dine-in or takeaway only.');
        }

        if ($items === []) {
            throw new DomainException('Add at least one item.');
        }

        $owner = User::query()->withoutGlobalScopes()->find(
            (int) Setting::get(KioskStaffPin::ACTOR_KEY)
        );
        if (! $owner) {
            throw new DomainException('The kiosk PIN owner no longer exists.');
        }

        $lines = [];
        foreach (array_values($items) as $i => $item) {
            $lines[] = array_filter([
                'line_id' => 'k'.($i + 1),
                'product_id' => (int) $item['product_id'],
                'qty' => max(1, (int) ($item['qty'] ?? 1)),
                // Keys are option ids; values are a value id (single choice) or a list of value ids.
                'options' => $this->optionsFor($item),
                // Surprise-wheel free item: the checkout verifies the code and prices the line at ₹0.
                'free_reward' => isset($item['free_reward']) ? (string) $item['free_reward'] : null,
            ], fn ($v) => $v !== null);
        }

        $extra = [];
        if ($customerId !== null) {
            $extra['customer_id'] = $customerId;
        }
        if ($voucherCode !== null && $voucherCode !== '') {
            $extra['voucher_code'] = $voucherCode;
        }

        return [[
            ...$extra,
            'branch_id' => $branchId,
            'menu_id' => $menuId,
            'register_id' => $session['register_id'],
            'session_id' => $session['session_id'],
            'submit_action' => ($sendToKitchen ? PosSubmitAction::SendToKitchen : PosSubmitAction::HoldOrder)->value,
            'source' => $source,
            'type' => $type,
            'items' => $lines,
        ], $owner];
    }
}
