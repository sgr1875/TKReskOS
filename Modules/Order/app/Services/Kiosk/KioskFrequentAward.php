<?php

namespace Modules\Order\Services\Kiosk;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Setting\Models\Setting;
use Modules\Voucher\Models\Voucher;

/**
 * Frequent-customer award for the kiosk. When a customer identified by WhatsApp number has already paid
 * for more than the configured number of visits and the bill reaches the minimum, a single-use percentage
 * voucher is issued to that customer (random within the configured range, or a fixed percentage).
 * The voucher is restricted to the customer through its meta, so the existing voucher checks enforce it.
 */
class KioskFrequentAward
{
    public const SETTING_KEY = 'kiosk_frequent_award';

    /** @return array{enabled: bool, min_previous_visits: int, mode: string, percent: float, min_percent: float, max_percent: float, min_bill: float} */
    public static function config(): array
    {
        $saved = (array) setting(self::SETTING_KEY, []);

        return [
            'enabled' => (bool) ($saved['enabled'] ?? false),
            'min_previous_visits' => max(0, (int) ($saved['min_previous_visits'] ?? 2)),
            'mode' => ($saved['mode'] ?? 'random') === 'fixed' ? 'fixed' : 'random',
            'percent' => (float) ($saved['percent'] ?? 10),
            'min_percent' => (float) ($saved['min_percent'] ?? 5),
            'max_percent' => (float) ($saved['max_percent'] ?? 15),
            'min_bill' => max(0, (float) ($saved['min_bill'] ?? 0)),
        ];
    }

    /**
     * Validated settings to store: percentages within 0-100 and min <= max.
     *
     * @param  array<string, mixed>  $input
     * @return array{enabled: bool, min_previous_visits: int, mode: string, percent: float, min_percent: float, max_percent: float, min_bill: float}
     */
    public static function normalize(array $input): array
    {
        $min = min(100, max(0, (float) ($input['min_percent'] ?? 5)));
        $max = min(100, max(0, (float) ($input['max_percent'] ?? 15)));

        return [
            'enabled' => (bool) ($input['enabled'] ?? false),
            'min_previous_visits' => min(100, max(0, (int) ($input['min_previous_visits'] ?? 2))),
            'mode' => ($input['mode'] ?? 'random') === 'fixed' ? 'fixed' : 'random',
            'percent' => min(100, max(0, (float) ($input['percent'] ?? 10))),
            'min_percent' => min($min, $max),
            'max_percent' => max($min, $max),
            'min_bill' => min(100000, max(0, (float) ($input['min_bill'] ?? 0))),
        ];
    }

    /** Paid visits the customer has already made (cancelled, refunded and merged orders do not count). */
    public function previousVisits(int $customerId): int
    {
        return (int) DB::table('orders')
            ->where('customer_id', $customerId)
            ->where('payment_status', 'paid')
            ->whereNotIn('status', ['cancelled', 'refunded', 'merged'])
            ->count();
    }

    /** Nudge window: the customer is shown how much to add only when the bill is this close to the minimum. */
    public const NUDGE_WINDOW = 50;

    /**
     * How much more a VIP must add to reach the surprise-gift minimum. Returned only when the bill is within
     * NUDGE_WINDOW below the minimum and the customer already qualifies on visits, so the kiosk never promises
     * a gift that cannot be issued.
     *
     * @return array{min_bill: float, needed: float}|null
     */
    public function hint(int $customerId, ?float $bill): ?array
    {
        $cfg = self::config();
        if (! $cfg['enabled'] || $bill === null || $bill >= $cfg['min_bill']) {
            return null;
        }
        $needed = round($cfg['min_bill'] - $bill, 2);
        if ($needed > self::NUDGE_WINDOW) {
            return null;
        }
        if (DB::table('users')->where('id', $customerId)->value('customer_type') !== 'vip') {
            return null;
        }
        if ($this->previousVisits($customerId) < $cfg['min_previous_visits']) {
            return null;
        }

        return ['min_bill' => $cfg['min_bill'], 'needed' => $needed];
    }

    /**
     * Voucher code for this customer's award today, or null when not eligible. Reuses an unused award issued
     * today, so repeated quotes return the same code.
     */
    public function codeFor(int $customerId, int $branchId, float $bill): ?string
    {
        $cfg = self::config();
        if (! $cfg['enabled'] || $bill < $cfg['min_bill'] || $this->previousVisits($customerId) < $cfg['min_previous_visits']) {
            return null;
        }

        $existing = Voucher::query()
            ->where('meta->customer_id', $customerId)
            ->where('meta->award', 'frequent')
            ->whereDate('created_at', today())
            ->where('used', 0)
            ->where('is_active', 1)
            ->value('code');
        if ($existing) {
            // Awards issued before the voucher minimum was dropped carry a stricter, pre-tax minimum; clear it.
            Voucher::query()->where('code', $existing)->update(['minimum_spend' => null]);

            return $existing;
        }

        $percent = $cfg['mode'] === 'fixed'
            ? $cfg['percent']
            : (float) mt_rand((int) round($cfg['min_percent']), (int) round(max($cfg['min_percent'], $cfg['max_percent'])));

        $owner = (int) Setting::get(\Modules\Order\Services\Kiosk\KioskStaffPin::ACTOR_KEY);
        $voucher = new Voucher;
        $voucher->forceFill([
            'name' => 'Frequent customer award',
            'code' => 'FA'.strtoupper(Str::random(8)),
            'description' => 'Issued automatically by the kiosk for customer #'.$customerId,
            'type' => 'percent',
            'value' => $percent,
            'minimum_spend' => null,
            'usage_limit' => 1,
            'per_customer_limit' => 1,
            'used' => 0,
            'is_active' => 1,
            'start_date' => today()->toDateString(),
            'end_date' => today()->toDateString(),
            'branch_id' => $branchId,
            'created_by' => $owner ?: null,
            'meta' => ['customer_id' => $customerId, 'award' => 'frequent'],
        ]);
        $voucher->save();

        return $voucher->code;
    }
}
