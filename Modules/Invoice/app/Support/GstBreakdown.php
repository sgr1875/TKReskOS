<?php

namespace Modules\Invoice\Support;

/**
 * Splits GST on an invoice into CGST + SGST (supply within the seller's state) or IGST (supply to another state).
 *
 * Input rows are the tax summary rows (name, code, rate, amount, currency, scope, type). Non-GST rows, such as VAT or
 * a service charge, pass through unchanged. When either state is unknown the supply is treated as intra-state.
 */
final class GstBreakdown
{
    /**
     * @param  list<array<string, mixed>>  $taxes
     * @return list<array<string, mixed>>
     */
    public static function split(array $taxes, ?string $sellerState, ?string $buyerState): array
    {
        $interState = self::isInterState($sellerState, $buyerState);
        $rows = [];

        foreach ($taxes as $tax) {
            if (! self::isGst($tax)) {
                $rows[] = $tax;

                continue;
            }

            $rate = round((float) ($tax['rate'] ?? 0), 4);
            $amount = round((float) ($tax['amount'] ?? 0), 2);

            if ($interState) {
                $rows[] = self::row($tax, 'IGST', $rate, $amount);

                continue;
            }

            $cgst = round($amount / 2, 2);
            $sgst = round($amount - $cgst, 2);
            $halfRate = round($rate / 2, 4);

            $rows[] = self::row($tax, 'CGST', $halfRate, $cgst);
            $rows[] = self::row($tax, 'SGST', $halfRate, $sgst);
        }

        return $rows;
    }

    public static function isInterState(?string $sellerState, ?string $buyerState): bool
    {
        $seller = self::normalizeState($sellerState);
        $buyer = self::normalizeState($buyerState);

        return $seller !== '' && $buyer !== '' && $seller !== $buyer;
    }

    /**
     * @param  array<string, mixed>  $tax
     */
    private static function isGst(array $tax): bool
    {
        $code = strtoupper((string) ($tax['code'] ?? ''));
        if ($code === 'GST' || str_starts_with($code, 'GST_')) {
            return true;
        }

        return str_contains(strtoupper((string) ($tax['name'] ?? '')), 'GST');
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    private static function row(array $source, string $label, float $rate, float $amount): array
    {
        return [
            'key' => $source['key'] ?? null,
            'tax_id' => $source['tax_id'] ?? null,
            'name' => $label,
            'code' => $label,
            'rate' => $rate,
            'type' => $source['type'] ?? 'exclusive',
            'scope' => $source['scope'] ?? 'global',
            'compound' => false,
            'amount' => $amount,
            'currency' => $source['currency'] ?? null,
            'currency_rate' => $source['currency_rate'] ?? 1.0,
        ];
    }

    private static function normalizeState(?string $state): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $state) ?? ''));
    }
}
