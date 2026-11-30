<?php

namespace Modules\Order\Services\Kiosk;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Builds the receipt shown on the kiosk after payment (80 mm thermal layout).
 * All amounts are in the order's currency and rounded to 2 decimals.
 */
final class KioskReceipt
{
    public static function build(int $orderId): array
    {
        $order = DB::table('orders')->where('id', $orderId)
            ->first(['id', 'branch_id', 'reference_no', 'order_number', 'type', 'subtotal', 'total', 'currency', 'created_at']);
        if (! $order) {
            return [];
        }

        $branch = DB::table('branches')->where('id', $order->branch_id)
            ->first(['name', 'legal_name', 'address_line1', 'city', 'phone', 'vat_tin', 'timezone']);
        $tz = $branch->timezone ?: 'UTC';

        $lines = DB::table('order_products as op')
            ->join('products as p', 'p.id', '=', 'op.product_id')
            ->where('op.order_id', $orderId)
            ->orderBy('op.id')
            ->get(['p.name', 'op.quantity', 'op.unit_price', 'op.subtotal', 'op.tax_total', 'op.total']);

        $charges = DB::table('order_charges')->where('order_id', $orderId)
            ->get(['name', 'amount']);

        $taxes = DB::table('order_taxes')->where('order_id', $orderId)
            ->selectRaw('name, SUM(amount) AS amount')->groupBy('name')->get();

        $payments = DB::table('payments')->where('order_id', $orderId)->whereNull('voided_at')
            ->get(['method', 'amount', 'transaction_id', 'received_at']);

        $money = fn ($v) => round((float) $v, 2);

        $itemsSubtotal = $lines->sum(fn ($l) => (float) $l->subtotal);
        $taxTotal = $lines->sum(fn ($l) => (float) $l->tax_total);

        return [
            'branch' => self::text($branch->name),
            'legal_name' => (string) ($branch->legal_name ?? ''),
            'address' => trim(implode(', ', array_filter([$branch->address_line1, $branch->city]))),
            'phone' => (string) ($branch->phone ?? ''),
            'vat_tin' => (string) ($branch->vat_tin ?? ''),
            'order_no' => (string) ($order->order_number ?: $order->reference_no),
            'reference' => (string) $order->reference_no,
            'type' => $order->type === 'takeaway' ? 'Takeaway' : 'Dine-in',
            'date' => CarbonImmutable::parse($order->created_at)->timezone($tz)->format('d M Y, h:i A'),
            'currency' => (string) ($order->currency ?: 'INR'),
            'lines' => $lines->map(fn ($l) => [
                'name' => self::text($l->name),
                'qty' => (int) $l->quantity,
                'unit' => $money($l->unit_price),
                'amount' => $money($l->total),
            ])->values()->all(),
            'items_subtotal' => $money($itemsSubtotal),
            'charges' => $charges->map(fn ($c) => ['name' => self::text($c->name), 'amount' => $money($c->amount)])->values()->all(),
            'taxes' => $taxes->map(fn ($t) => ['name' => self::text($t->name), 'amount' => $money($t->amount)])->values()->all(),
            'tax_total' => $money($taxTotal),
            'total' => $money($order->total),
            'payments' => $payments->map(fn ($p) => [
                'method' => self::methodLabel((string) $p->method),
                'amount' => $money($p->amount),
                'reference' => (string) ($p->transaction_id ?? ''),
            ])->values()->all(),
            'footer' => 'Thank you! Please wait for your number to be called.',
        ];
    }

    private static function methodLabel(string $method): string
    {
        return match ($method) {
            'mobile_wallet' => 'UPI',
            'cash' => 'Cash',
            'card' => 'Card',
            default => ucfirst(str_replace('_', ' ', $method)),
        };
    }

    private static function text(mixed $json): string
    {
        $decoded = is_string($json) ? json_decode($json, true) : $json;
        if (is_array($decoded)) {
            return (string) ($decoded['en'] ?? reset($decoded) ?? '');
        }

        return (string) $json;
    }
}
