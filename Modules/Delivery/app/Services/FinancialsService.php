<?php

namespace Modules\Delivery\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Delivery;
use Modules\Delivery\Models\DeliveryCodHandover;
use Modules\Delivery\Models\DeliveryPayoutBatch;
use Modules\Delivery\Models\DeliveryPayoutIssue;
use Modules\Delivery\Models\DeliveryDriverEarning;
use Modules\Delivery\Models\DeliverySetting;
use Modules\Delivery\Models\Rider;

/**
 * Driver money: the per-delivery earning ledger and the cash-on-delivery balance each driver owes the branch.
 *
 * Earning = the branch's flat driver_fee_per_delivery, written once when a delivery is marked delivered.
 * COD balance = cash collected on delivered COD orders minus cash the driver has handed over.
 */
class FinancialsService
{
    /** Write the earning for a delivered order. Safe to call twice: one line per delivery. */
    public function recordDeliveryEarning(Delivery $delivery): ?DeliveryDriverEarning
    {
        if ($delivery->status !== Delivery::DELIVERED || ! $delivery->rider_id) {
            return null;
        }

        $rate = (float) DeliverySetting::forBranch((int) $delivery->branch_id)->driver_fee_per_delivery;

        return DeliveryDriverEarning::query()->firstOrCreate(
            ['delivery_id' => $delivery->id],
            [
                'branch_id' => $delivery->branch_id,
                'rider_id' => $delivery->rider_id,
                'amount' => round($rate, 2),
                'status' => DeliveryDriverEarning::PENDING,
            ],
        );
    }

    public function voidEarning(DeliveryDriverEarning $earning, string $reason): DeliveryDriverEarning
    {
        if ($earning->status === DeliveryDriverEarning::VOIDED) {
            throw ValidationException::withMessages(['earning' => 'This earning is already voided.']);
        }
        if ($earning->payout_batch_id) {
            throw ValidationException::withMessages(['earning' => 'This earning was already paid out. Resolve it with a payout issue instead.']);
        }

        $earning->update([
            'status' => DeliveryDriverEarning::VOIDED,
            'void_reason' => mb_substr(trim($reason), 0, 255),
            'voided_at' => now(),
        ]);

        return $earning->refresh();
    }

    /** A driver's pending earnings in the optional date range (voided lines excluded). */
    public function earningsTotal(int $riderId, ?string $from = null, ?string $to = null): float
    {
        return round((float) DeliveryDriverEarning::query()
            ->where('rider_id', $riderId)
            ->where('status', DeliveryDriverEarning::PENDING)
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from.' 00:00:00'))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to.' 23:59:59'))
            ->sum('amount'), 2);
    }

    /** Cash collected on COD orders this driver delivered, minus everything already handed over. */
    public function codBalance(int $riderId): float
    {
        $collected = (float) Delivery::query()
            ->where('rider_id', $riderId)
            ->where('status', Delivery::DELIVERED)
            ->where('is_cod', true)
            ->sum('cod_collected');

        $handedOver = (float) DeliveryCodHandover::query()->where('rider_id', $riderId)->sum('amount');

        return round($collected - $handedOver, 2);
    }

    /** Record cash the driver gave back. Cannot exceed what the driver owes. */
    public function recordHandover(Rider $rider, float $amount, ?string $actor = null, ?string $notes = null): DeliveryCodHandover
    {
        $amount = round($amount, 2);

        return DB::transaction(function () use ($rider, $amount, $actor, $notes) {
            // Lock the rider row so two handovers cannot both pass the balance check.
            Rider::query()->whereKey($rider->id)->lockForUpdate()->first();

            $owed = $this->codBalance($rider->id);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Enter an amount greater than zero.']);
            }
            if ($amount > $owed + 0.001) {
                throw ValidationException::withMessages([
                    'amount' => 'The driver owes '.number_format(max($owed, 0), 2).' at the moment.',
                ]);
            }

            return DeliveryCodHandover::create([
                'branch_id' => $rider->branch_id,
                'rider_id' => $rider->id,
                'amount' => $amount,
                'recorded_by' => $actor ? mb_substr($actor, 0, 60) : null,
                'notes' => $notes ? mb_substr(trim($notes), 0, 255) : null,
            ]);
        });
    }

    /** Earnings that are still pending and not yet part of a payout. */
    public function unpaidTotal(int $riderId): float
    {
        return round((float) DeliveryDriverEarning::query()
            ->where('rider_id', $riderId)
            ->where('status', DeliveryDriverEarning::PENDING)
            ->whereNull('payout_batch_id')
            ->sum('amount'), 2);
    }

    /**
     * Mark a driver's unpaid earnings (created in the date range) as paid in one batch.
     * Nothing is paid twice: linked earnings leave the unpaid pool.
     */
    public function createPayout(Rider $rider, string $from, string $to, ?string $reference, ?string $notes, ?string $actor): DeliveryPayoutBatch
    {
        return DB::transaction(function () use ($rider, $from, $to, $reference, $notes, $actor) {
            Rider::query()->whereKey($rider->id)->lockForUpdate()->first();

            $earnings = DeliveryDriverEarning::query()
                ->where('rider_id', $rider->id)
                ->where('status', DeliveryDriverEarning::PENDING)
                ->whereNull('payout_batch_id')
                ->where('created_at', '>=', $from.' 00:00:00')
                ->where('created_at', '<=', $to.' 23:59:59')
                ->lockForUpdate()
                ->get();

            if ($earnings->isEmpty()) {
                throw ValidationException::withMessages(['period' => 'There are no unpaid earnings in this period.']);
            }

            $batch = DeliveryPayoutBatch::query()->create([
                'branch_id' => $rider->branch_id,
                'rider_id' => $rider->id,
                'period_from' => $from,
                'period_to' => $to,
                'total' => round((float) $earnings->sum('amount'), 2),
                'reference' => $reference ? mb_substr(trim($reference), 0, 80) : null,
                'paid_by' => $actor ? mb_substr($actor, 0, 60) : null,
                'paid_at' => now(),
                'notes' => $notes ? mb_substr(trim($notes), 0, 255) : null,
            ]);

            DeliveryDriverEarning::query()->whereIn('id', $earnings->pluck('id'))->update(['payout_batch_id' => $batch->id]);

            return $batch->refresh();
        });
    }

    public function raiseIssue(Rider $rider, string $message, ?int $earningId, ?string $actor): DeliveryPayoutIssue
    {
        if ($earningId !== null && ! DeliveryDriverEarning::query()->whereKey($earningId)->where('rider_id', $rider->id)->exists()) {
            throw ValidationException::withMessages(['earning_id' => 'That earning does not belong to this driver.']);
        }

        return DeliveryPayoutIssue::query()->create([
            'branch_id' => $rider->branch_id,
            'rider_id' => $rider->id,
            'earning_id' => $earningId,
            'message' => mb_substr(trim($message), 0, 500),
            'status' => DeliveryPayoutIssue::OPEN,
            'raised_by' => $actor ? mb_substr($actor, 0, 60) : null,
        ]);
    }

    public function resolveIssue(DeliveryPayoutIssue $issue, string $resolution): DeliveryPayoutIssue
    {
        if ($issue->status === DeliveryPayoutIssue::RESOLVED) {
            throw ValidationException::withMessages(['issue' => 'This issue is already resolved.']);
        }

        $issue->update([
            'status' => DeliveryPayoutIssue::RESOLVED,
            'resolution' => mb_substr(trim($resolution), 0, 255),
            'resolved_at' => now(),
        ]);

        return $issue->refresh();
    }

    /**
     * Day-by-day figures for the financial analytics screen: delivered orders, fees, COD collected
     * and earnings (voided excluded). Grouped in PHP so it behaves the same on MySQL and SQLite.
     *
     * @return array<int, array{date: string, delivered: int, delivery_fees: float, cod_collected: float, earnings: float}>
     */
    public function dailyAnalytics(int $branchId, string $from, string $to): array
    {
        $days = [];
        $init = fn (string $date) => ['date' => $date, 'delivered' => 0, 'delivery_fees' => 0.0, 'cod_collected' => 0.0, 'earnings' => 0.0];

        Delivery::query()
            ->where('branch_id', $branchId)
            ->where('status', Delivery::DELIVERED)
            ->whereBetween('delivered_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->get(['delivered_at', 'delivery_fee', 'is_cod', 'cod_collected'])
            ->each(function (Delivery $d) use (&$days, $init) {
                $date = $d->delivered_at->format('Y-m-d');
                $days[$date] ??= $init($date);
                $days[$date]['delivered']++;
                $days[$date]['delivery_fees'] += (float) $d->delivery_fee;
                $days[$date]['cod_collected'] += $d->is_cod ? (float) $d->cod_collected : 0;
            });

        DeliveryDriverEarning::query()
            ->where('branch_id', $branchId)
            ->where('status', DeliveryDriverEarning::PENDING)
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->get(['created_at', 'amount'])
            ->each(function (DeliveryDriverEarning $e) use (&$days, $init) {
                $date = $e->created_at->format('Y-m-d');
                $days[$date] ??= $init($date);
                $days[$date]['earnings'] += (float) $e->amount;
            });

        ksort($days);

        return array_values(array_map(fn ($r) => [
            'date' => $r['date'],
            'delivered' => $r['delivered'],
            'delivery_fees' => round($r['delivery_fees'], 2),
            'cod_collected' => round($r['cod_collected'], 2),
            'earnings' => round($r['earnings'], 2),
        ], $days));
    }
}
