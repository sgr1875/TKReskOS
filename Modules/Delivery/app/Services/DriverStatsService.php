<?php

namespace Modules\Delivery\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Modules\Delivery\Models\Delivery;
use Modules\Delivery\Models\Rider;
use Modules\Sms\Services\WhatsApp\WhatsAppService;
use Throwable;

/**
 * Completed orders and earnings for a driver over a time window, and the shift summary sent to the driver.
 * Earnings are the delivery fee on completed orders. Targets and tiers live in IncentiveService.
 */
class DriverStatsService
{
    public const TZ = 'Asia/Kolkata';

    /** @return array{orders: int, earned: float, cod: float} */
    public function completed(Rider $rider, ?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $row = Delivery::query()
            ->where('rider_id', $rider->id)
            ->where('status', Delivery::DELIVERED)
            ->when($from, fn ($q) => $q->where('delivered_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('delivered_at', '<=', $to))
            ->selectRaw('COUNT(*) AS orders, COALESCE(SUM(delivery_fee), 0) AS earned, COALESCE(SUM(CASE WHEN is_cod THEN cod_collected ELSE 0 END), 0) AS cod')
            ->first();

        return [
            'orders' => (int) ($row->orders ?? 0),
            'earned' => round((float) ($row->earned ?? 0), 2),
            'cod' => round((float) ($row->cod ?? 0), 2),
        ];
    }

    /**
     * The shift summary as WhatsApp text, filled into the saved (or default) shift_summary template.
     */
    public function shiftMessage(Rider $rider, ?string $tierChangedFrom = null): string
    {
        // Resolved here rather than injected: IncentiveService depends on this class.
        $incentives = app(IncentiveService::class);
        $from = $rider->on_duty_since ? $rider->on_duty_since->copy() : now(self::TZ)->startOfDay()->utc();
        $shift = $this->completed($rider, $from, now());
        $progress = $incentives->progress($rider);
        $golden = $progress['tier'] === Rider::TIER_GOLDEN;

        $tierChange = '';
        if ($tierChangedFrom !== null && $tierChangedFrom !== $progress['tier']) {
            $tierChange = $golden
                ? '🎉🎉 <b>Congratulations!</b> You are now a <b>Golden Rider Partner</b> 🥇 and get first pick of new orders.<br>'
                : '📉 Your tier is now <b>Silver Rider Partner</b> 🥈.<br>';
        }

        return app(MessageTemplateService::class)->render('shift_summary', [
            'name' => e($this->firstName($rider)),
            'orders' => (string) $shift['orders'],
            'earned' => 'Rs '.number_format($shift['earned'], 2),
            'cash_line' => $shift['cod'] > 0 ? '<br>💵 Cash collected: <b>Rs '.number_format($shift['cod'], 2).'</b>' : '',
            'targets' => $this->targetLines($progress),
            'tier_change' => $tierChange,
            'tier' => $golden ? '🥇 <b>Tier:</b> Golden Rider Partner' : '🥈 <b>Tier:</b> Silver Rider Partner',
            'encouragement' => e((string) $progress['message']),
        ]);
    }

    /** One pair of lines per period with a target: the progress bar, then the bonus status. */
    private function targetLines(array $progress): string
    {
        $emoji = ['daily' => '📅', 'weekly' => '📆', 'monthly' => '🗓️'];
        $lines = [];
        foreach (IncentiveService::PERIODS as $k) {
            $p = $progress[$k];
            if ($p['target'] <= 0) {
                continue;
            }
            $status = $p['achieved'] ? '✅ Bonus earned 🎉' : '🎁 Rs '.number_format($p['bonus'], 0).' at target';
            $lines[] = "{$emoji[$k]} {$p['label']}: ".$this->bar($p['percent'])." <b>{$p['orders']}/{$p['target']}</b>";
            $lines[] = "&nbsp;&nbsp;&nbsp;{$status}";
        }

        return $lines ? implode('<br>', $lines) : 'No targets set yet.';
    }

    private function firstName(Rider $rider): string
    {
        return explode(' ', trim((string) $rider->name))[0] ?: 'there';
    }

    /** Ten-cell progress bar made of emoji squares. */
    private function bar(int $percent): string
    {
        $filled = max(0, min(10, intdiv($percent, 10)));

        return str_repeat('🟩', $filled).str_repeat('⬜', 10 - $filled);
    }

    /** Send the shift summary on WhatsApp. Failures are logged, never thrown, so going offline still works. */
    public function sendShiftSummary(Rider $rider, ?string $tierChangedFrom = null): void
    {
        try {
            $whatsapp = app(WhatsAppService::class)->forBranch((int) $rider->branch_id);
            if ($whatsapp->enabled()) {
                $whatsapp->sendText($rider->phone, $this->shiftMessage($rider, $tierChangedFrom));
            }
        } catch (Throwable $e) {
            Log::warning('Driver shift summary not sent', ['rider_id' => $rider->id, 'error' => $e->getMessage()]);
        }
    }
}
