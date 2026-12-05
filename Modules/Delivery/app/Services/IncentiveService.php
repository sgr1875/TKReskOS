<?php

namespace Modules\Delivery\Services;

use Carbon\CarbonInterface;
use Modules\Delivery\Models\DeliveryIncentive;
use Modules\Delivery\Models\Rider;

/**
 * Branch-wide daily, weekly and monthly targets and the Silver / Golden Rider Partner tier.
 *
 * Golden rule (automatic tier): the driver has reached both the weekly and the monthly target in the current
 * period. The tier is re-checked when a driver goes off duty. An admin can pin a tier by hand; "auto" hands it
 * back to the rule.
 */
class IncentiveService
{
    public const PERIODS = ['daily', 'weekly', 'monthly'];

    public function __construct(private DriverStatsService $stats) {}

    public function rules(int $branchId): DeliveryIncentive
    {
        return DeliveryIncentive::query()->firstOrCreate(['branch_id' => $branchId], [
            'daily_target' => 0, 'daily_bonus' => 0, 'weekly_target' => 0, 'weekly_bonus' => 0,
            'monthly_target' => 0, 'monthly_bonus' => 0,
        ]);
    }

    /**
     * @return array{daily: array, weekly: array, monthly: array, tier: string, tier_manual: bool, golden_qualifies: bool, message: string}
     */
    public function progress(Rider $rider, ?DeliveryIncentive $rules = null): array
    {
        $rules ??= $this->rules((int) $rider->branch_id);
        $tz = DriverStatsService::TZ;
        $starts = [
            'daily' => now($tz)->startOfDay(),
            'weekly' => now($tz)->startOfWeek(CarbonInterface::MONDAY),
            'monthly' => now($tz)->startOfMonth(),
        ];
        $targets = [
            'daily' => [(int) $rules->daily_target, (float) $rules->daily_bonus, 'Today'],
            'weekly' => [(int) $rules->weekly_target, (float) $rules->weekly_bonus, 'This week'],
            'monthly' => [(int) $rules->monthly_target, (float) $rules->monthly_bonus, 'This month'],
        ];

        $out = [];
        foreach (self::PERIODS as $period) {
            [$target, $bonus, $label] = $targets[$period];
            $done = $this->stats->completed($rider, $starts[$period]->utc());
            $orders = $done['orders'];
            $achieved = $target > 0 && $orders >= $target;
            $out[$period] = [
                'label' => $label,
                'orders' => $orders,
                'earned' => $done['earned'],
                'target' => $target,
                'bonus' => round($bonus, 2),
                'achieved' => $achieved,
                'bonus_earned' => $achieved ? round($bonus, 2) : 0.0,
                'percent' => $target > 0 ? min(100, intdiv($orders * 100, $target)) : 0,
                'remaining' => max(0, $target - $orders),
            ];
        }

        $qualifies = $this->qualifiesForGolden($out);

        return $out + [
            'tier' => $rider->tier ?: Rider::TIER_SILVER,
            'tier_manual' => (bool) $rider->tier_manual,
            'golden_qualifies' => $qualifies,
            'message' => $this->encouragement($out, $rider->tier === Rider::TIER_GOLDEN, $qualifies),
        ];
    }

    /** Recompute the automatic tier. Returns [previous, current]. Manual tiers are left alone. */
    public function evaluateTier(Rider $rider): array
    {
        $previous = $rider->tier ?: Rider::TIER_SILVER;
        if ($rider->tier_manual) {
            return [$previous, $previous];
        }

        $qualifies = $this->qualifiesForGolden($this->periodsFor($rider));
        $next = $qualifies ? Rider::TIER_GOLDEN : Rider::TIER_SILVER;
        if ($next !== $previous) {
            $rider->update(['tier' => $next, 'tier_changed_at' => now()]);
        }

        return [$previous, $next];
    }

    /** Admin choice: a fixed tier, or null to go back to the automatic rule. */
    public function setTier(Rider $rider, ?string $tier): Rider
    {
        if ($tier === null) {
            $rider->update(['tier_manual' => false]);
            $this->evaluateTier($rider->refresh());
        } else {
            $rider->update(['tier' => $tier, 'tier_manual' => true, 'tier_changed_at' => now()]);
        }

        return $rider->refresh();
    }

    /** Weekly and monthly targets both reached, and both are set. */
    private function qualifiesForGolden(array $periods): bool
    {
        return $periods['weekly']['target'] > 0 && $periods['monthly']['target'] > 0
            && $periods['weekly']['achieved'] && $periods['monthly']['achieved'];
    }

    /** Only the parts needed for the tier decision, without the message. */
    private function periodsFor(Rider $rider): array
    {
        return $this->progress($rider);
    }

    private function encouragement(array $p, bool $golden, bool $qualifies): string
    {
        $anyTarget = collect(self::PERIODS)->contains(fn (string $k) => $p[$k]['target'] > 0);
        if (! $anyTarget) {
            return 'Your branch has not set targets yet. Keep delivering.';
        }
        if ($golden && $qualifies) {
            return 'You are a Golden Rider Partner. You get first pick of new orders. Keep it up.';
        }

        $phrase = ['daily' => 'today', 'weekly' => 'this week', 'monthly' => 'this month'];

        // The nearest period that is still open, starting with today.
        foreach (self::PERIODS as $k) {
            $period = $p[$k];
            if ($period['target'] > 0 && ! $period['achieved']) {
                $left = $period['remaining'];
                $unit = $left === 1 ? 'delivery' : 'deliveries';
                $bonus = $period['bonus'] > 0 ? ' for Rs '.number_format($period['bonus'], 0).' bonus' : '';
                $line = $left <= 3
                    ? "Only {$left} more {$unit} {$phrase[$k]}{$bonus}. You can do it!"
                    : "{$left} more {$unit} {$phrase[$k]} to hit your target{$bonus}.";

                if (! $golden && $p['monthly']['target'] > 0 && $p['weekly']['target'] > 0) {
                    $line .= ' Reach your weekly and monthly targets to become a Golden Rider Partner.';
                }

                return $line;
            }
        }

        return 'Every target reached this period. Well done.';
    }
}
