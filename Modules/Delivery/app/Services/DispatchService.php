<?php

namespace Modules\Delivery\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Delivery;
use Modules\Delivery\Models\Rider;

/**
 * Driver pool. A new delivery is offered to every online driver at once. The first driver to accept
 * gets it (row lock on the delivery). Staff can assign a driver manually at any time, which withdraws
 * the open offers. Deliveries still unassigned are offered to drivers who come online later.
 */
class DispatchService
{
    /** A driver counts as online only if the app has reported a location this recently. */
    public const LOCATION_FRESH_SECONDS = 120;

    public function __construct(private DeliveryFeeService $geo) {}

    public function setOnline(Rider $rider, bool $online, ?float $lat = null, ?float $lng = null): Rider
    {
        $wasOnline = (bool) $rider->is_online;
        $updates = ['is_online' => $online];
        if ($lat !== null && $lng !== null) {
            $updates += ['latitude' => $lat, 'longitude' => $lng, 'location_at' => now()];
        }
        if ($online && ! $wasOnline) {
            $updates['on_duty_since'] = now();
        }
        $rider->update($updates);

        if (! $online) {
            // Going offline releases open offers so the order goes to someone else.
            DB::table('delivery_offers')->where('rider_id', $rider->id)->where('status', 'sent')
                ->update(['status' => 'expired', 'responded_at' => now()]);
        }

        $rider = $rider->refresh();
        if (! $online && $wasOnline) {
            // The shift has ended: re-check the tier, send this shift's numbers, then start the next shift clean.
            [$tierBefore] = app(IncentiveService::class)->evaluateTier($rider);
            $rider = $rider->refresh();
            app(DriverStatsService::class)->sendShiftSummary($rider, $tierBefore);
            $rider->update(['on_duty_since' => null]);
            $rider = $rider->refresh();
        }

        return $rider;
    }

    public function updateLocation(Rider $rider, float $lat, float $lng): Rider
    {
        $rider->update(['latitude' => $lat, 'longitude' => $lng, 'location_at' => now()]);

        return $rider->refresh();
    }

    /** Offer a delivery to every online driver who has not been offered it yet. */
    public function broadcast(Delivery $delivery): int
    {
        if ($delivery->status !== Delivery::PENDING || $delivery->rider_id !== null || $delivery->paused_at !== null) {
            return 0;
        }

        $already = DB::table('delivery_offers')->where('delivery_id', $delivery->id)->pluck('rider_id')->all();
        $candidates = Rider::query()
            ->where('branch_id', $delivery->branch_id)
            ->where('is_active', true)
            ->where('onboarding_status', Rider::APPROVED)
            ->where('is_online', true)
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->where('location_at', '>=', now()->subSeconds(self::LOCATION_FRESH_SECONDS))
            ->whereNotIn('id', $already ?: [0])
            ->get();

        $target = $delivery->latitude !== null && $delivery->longitude !== null
            ? [(float) $delivery->latitude, (float) $delivery->longitude] : null;

        // Golden Rider Partners are listed first; within a tier the nearest driver comes first.
        $ranked = $candidates->sortBy(fn (Rider $r) => [
            $r->tier === Rider::TIER_GOLDEN ? 0 : 1,
            $target ? $this->geo->haversineKm((float) $r->latitude, (float) $r->longitude, $target[0], $target[1]) : 0,
        ]);

        foreach ($ranked as $rider) {
            DB::table('delivery_offers')->insert([
                'delivery_id' => $delivery->id, 'rider_id' => $rider->id, 'round' => (int) $delivery->dispatch_round + 1,
                'status' => 'sent', 'sent_at' => now(),
            ]);
            $this->push($rider, $delivery);
        }

        if ($ranked->isNotEmpty()) {
            $delivery->update([
                'dispatch_round' => (int) $delivery->dispatch_round + 1,
                'dispatched_at' => $delivery->dispatched_at ?? now(),
            ]);
        }

        return $ranked->count();
    }

    /** Offers stay open until a driver accepts, staff assign, or the delivery is cancelled. Unassigned deliveries reach drivers who come online later. */
    public function sweep(int $branchId): void
    {
        $waiting = Delivery::query()->where('branch_id', $branchId)->where('status', Delivery::PENDING)
            ->whereNull('rider_id')->whereNull('paused_at')->get();

        foreach ($waiting as $delivery) {
            $this->broadcast($delivery);
        }
    }

    /** Withdraws every open offer for a delivery (after a manual assignment or a cancel). */
    public static function withdrawOffers(int $deliveryId): void
    {
        DB::table('delivery_offers')->where('delivery_id', $deliveryId)->where('status', 'sent')
            ->update(['status' => 'lost', 'responded_at' => now()]);
    }

    /** Open offers for a driver (the app polls this). */
    public function offersFor(Rider $rider): array
    {
        return DB::table('delivery_offers as o')
            ->join('deliveries as d', 'd.id', '=', 'o.delivery_id')
            ->where('o.rider_id', $rider->id)->where('o.status', 'sent')
            ->where('d.status', Delivery::PENDING)->whereNull('d.rider_id')
            ->orderBy('o.id')
            ->get(['o.id as offer_id', 'd.id as delivery_id', 'd.order_id', 'd.customer_name', 'd.address', 'd.landmark',
                'd.order_total', 'd.delivery_fee', 'd.is_cod', 'd.latitude', 'd.longitude', 'o.sent_at'])
            ->map(fn ($r) => (array) $r)->all();
    }

    /** First driver to accept wins. Everyone else who was offered the delivery is marked lost. */
    public function accept(Rider $rider, int $offerId): Delivery
    {
        return DB::transaction(function () use ($rider, $offerId) {
            $offer = DB::table('delivery_offers')->where('id', $offerId)->where('rider_id', $rider->id)->lockForUpdate()->first();
            if (! $offer || $offer->status !== 'sent') {
                throw ValidationException::withMessages(['offer' => 'This order is no longer available.']);
            }
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($offer->delivery_id);
            if ($delivery->status !== Delivery::PENDING || $delivery->rider_id !== null || $delivery->paused_at !== null) {
                DB::table('delivery_offers')->where('id', $offerId)->update(['status' => 'lost', 'responded_at' => now()]);
                throw ValidationException::withMessages(['offer' => $delivery->rider_id !== null
                    ? 'This order has been assigned to another driver.'
                    : 'This order is no longer available.']);
            }

            $delivery->update(['rider_id' => $rider->id, 'status' => Delivery::ASSIGNED, 'assigned_at' => now()]);
            DB::table('delivery_offers')->where('id', $offerId)->update(['status' => 'accepted', 'responded_at' => now()]);
            DB::table('delivery_offers')->where('delivery_id', $delivery->id)->where('id', '!=', $offerId)
                ->where('status', 'sent')->update(['status' => 'lost', 'responded_at' => now()]);
            DB::table('delivery_events')->insert([
                'delivery_id' => $delivery->id, 'status' => Delivery::ASSIGNED, 'actor' => 'rider:'.$rider->name,
                'note' => 'Accepted from the driver pool', 'created_at' => now(),
            ]);

            return $delivery->refresh();
        });
    }

    public function reject(Rider $rider, int $offerId): void
    {
        DB::table('delivery_offers')->where('id', $offerId)->where('rider_id', $rider->id)->where('status', 'sent')
            ->update(['status' => 'rejected', 'responded_at' => now()]);
    }

    /** Push to the driver's phone. Needs Firebase; until then the app polls for offers. */
    private function push(Rider $rider, Delivery $delivery): void
    {
        // Filled in when the Firebase project and key are configured (FCM token is stored on the rider).
    }
}
