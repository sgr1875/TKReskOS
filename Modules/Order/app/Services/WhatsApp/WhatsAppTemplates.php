<?php

namespace Modules\Order\Services\WhatsApp;

use Illuminate\Support\Facades\DB;

/**
 * Message texts the WhatsApp bot sends. Each branch can override any key; a missing row uses the default.
 * Placeholders are written as {name} and filled by render(). Unknown placeholders are left as they are.
 */
class WhatsAppTemplates
{
    /** @var array<string, array{label: string, hint: string, body: string}> */
    public const DEFINITIONS = [
        'menu' => [
            'label' => 'Menu (sent for "menu", "hi", "hello", "hey", "start", "order")',
            'hint' => 'Placeholders: {lines} = the numbered item list',
            'body' => "Please reply with item numbers and quantities, for example: 1x2, 3\n{lines}\n\nReply \"cart\" to review, \"confirm\" to place the order, or \"cancel\" to start again.",
        ],
        'help' => [
            'label' => 'Help (text not understood)',
            'hint' => 'No placeholders',
            'body' => 'Reply "menu" to see the items. Then send numbers with quantities, for example: 1x2, 3',
        ],
        'added' => [
            'label' => 'After items are added',
            'hint' => 'Placeholders: {added} = items added, {problems} = any item that was not understood (may be empty)',
            'body' => "Added: {added}.\n{problems}Reply \"cart\" to review or \"confirm\" to place the order.",
        ],
        'cart' => [
            'label' => 'Cart review ("cart")',
            'hint' => 'Placeholders: {lines} = items in the cart, {total} = total before charges',
            'body' => "Your order:\n{lines}\nTotal (before any charges): Rs {total}\nReply \"confirm\" to place the order, or \"cancel\" to clear it.",
        ],
        'cart_empty' => [
            'label' => 'Cart is empty',
            'hint' => 'No placeholders',
            'body' => 'Your cart is empty. Reply "menu" to see the items.',
        ],
        'cancelled' => [
            'label' => 'After "cancel"',
            'hint' => 'No placeholders',
            'body' => 'Your order was cleared. Reply "menu" to start again.',
        ],
        'placed' => [
            'label' => 'Order placed ("confirm")',
            'hint' => 'Placeholders: {reference} = order reference, {total} = order total',
            'body' => 'Thank you. Your order {reference} is received. We will confirm it shortly and message you when it is ready for pickup.',
        ],
        'placed_failed' => [
            'label' => 'Order could not be placed (kitchen closed, item sold out)',
            'hint' => 'Placeholders: {reason} = the reason shown to the customer',
            'body' => 'Sorry, we could not place the order: {reason} Reply "cart" to review.',
        ],
        'placed_error' => [
            'label' => 'Order could not be placed (system error)',
            'hint' => 'No placeholders',
            'body' => 'Sorry, we could not place the order. Please try again in a moment.',
        ],
        'order_cancelled' => [
            'label' => 'Order cancelled by staff',
            'hint' => 'Placeholder: {reference}',
            'body' => 'Your order {reference} has been cancelled. Reply "menu" to order again.',
        ],
        'order_accepted' => [
            'label' => 'Website order accepted by staff',
            'hint' => 'Placeholder: {reference}',
            'body' => 'Thank you. Your order {reference} is confirmed and is being prepared.',
        ],
        'payment_confirmed' => [
            'label' => 'Website order payment confirmed',
            'hint' => 'Placeholders: {reference} = order reference, {amount} = amount paid',
            'body' => 'We have received your payment of {amount} for order {reference}. Thank you!',
        ],
        'outlet_closed' => [
            'label' => 'Outlet closed (sent instead of taking an order)',
            'hint' => 'Placeholder: {hours}',
            'body' => "Sorry, we are closed right now, so we cannot take orders. {hours}\nPlease message us again when we are open.",
        ],
        'closed' => [
            'label' => 'Ordering unavailable (no menu or session)',
            'hint' => 'No placeholders',
            'body' => 'Sorry, we cannot take orders right now.',
        ],
        'none_available' => [
            'label' => 'Nothing available to order',
            'hint' => 'No placeholders',
            'body' => 'Sorry, nothing is available to order right now.',
        ],
        'too_many_items' => [
            'label' => 'Too many items in one order',
            'hint' => 'Placeholders: {max} = the maximum number of items',
            'body' => 'An order can have at most {max} items. Reply "confirm" or "cancel".',
        ],
        'menu_card' => [
            'label' => 'Menu picture caption (sent with the menu card image)',
            'hint' => 'No placeholders',
            'body' => 'Our menu. Reply with the item numbers, for example "1x2, 3", then "confirm".',
        ],
        'system_error' => [
            'label' => 'Unexpected error while handling a message',
            'hint' => 'No placeholders',
            'body' => 'Sorry, we could not process that message. Please try again in a minute.',
        ],
        'payment_received' => [
            'label' => 'Payment reference received (after the customer sends the 12-digit UPI reference)',
            'hint' => 'Placeholders: {reference} = order reference, {utr} = the UPI reference',
            'body' => 'Thank you. We received payment reference {utr} for order {reference}. We will confirm it shortly.',
        ],
        'payment_no_order' => [
            'label' => 'Payment reference sent but no order is waiting for payment',
            'hint' => 'No placeholders',
            'body' => 'We could not find an order waiting for payment. Reply "menu" to place a new order.',
        ],
        'payment_qr' => [
            'label' => 'Bill QR (sent with the UPI QR image after the order is placed)',
            'hint' => 'Placeholders: {reference} = order reference, {total} = bill amount, {payee} = name the QR pays to',
            'body' => "Bill for order {reference}: Rs {total}\nScan this UPI QR code to pay to {payee}, then send the payment screenshot here.",
        ],
    ];

    /** Defaults and branch overrides, keyed by message key. */
    public static function forBranch(int $branchId): array
    {
        $overrides = DB::table('wa_order_templates')->where('branch_id', $branchId)->pluck('body', 'key')->all();
        $out = [];
        foreach (self::DEFINITIONS as $key => $def) {
            $body = $overrides[$key] ?? null;
            $out[$key] = is_string($body) && trim($body) !== '' ? $body : $def['body'];
        }

        return $out;
    }

    /** @param  array<string, scalar|null>  $vars */
    public static function render(int $branchId, string $key, array $vars = []): string
    {
        $body = self::forBranch($branchId)[$key] ?? (self::DEFINITIONS[$key]['body'] ?? '');
        $replace = [];
        foreach ($vars as $name => $value) {
            $replace['{'.$name.'}'] = (string) $value;
        }

        return strtr($body, $replace);
    }
}
