<?php

namespace Modules\Delivery\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Kreait\Firebase\Exception\FirebaseException;
use Kreait\Firebase\Exception\Messaging\InvalidMessage;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Exception\MessagingException;
use Kreait\Firebase\Messaging\AndroidConfig;
use Kreait\Firebase\Messaging\CloudMessage;
use Modules\Delivery\Models\Delivery;
use Modules\Delivery\Models\DeliveryEvent;
use Modules\Delivery\Models\Rider;
use Modules\Sms\Services\WhatsApp\WhatsAppService;
use Throwable;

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
            $offerId = DB::table('delivery_offers')->insertGetId([
                'delivery_id' => $delivery->id, 'rider_id' => $rider->id, 'round' => (int) $delivery->dispatch_round + 1,
                'status' => 'sent', 'sent_at' => now(),
            ]);
            $this->push($rider, $delivery, $offerId);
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
        $declined = DB::table('delivery_offers')->where('id', $offerId)->where('rider_id', $rider->id)->where('status', 'sent')
            ->update(['status' => 'rejected', 'responded_at' => now()]);
        if ($declined === 0) {
            return;
        }

        $deliveryId = (int) DB::table('delivery_offers')->where('id', $offerId)->value('delivery_id');
        $delivery = Delivery::find($deliveryId);
        if (! $delivery) {
            return;
        }

        // The delivery stays pending. Record the decline so staff can see it in the delivery log.
        DeliveryEvent::create([
            'delivery_id' => $delivery->id,
            'status' => Delivery::PENDING,
            'actor' => Str::limit('rider:'.$rider->name, 60, ''),
            'note' => 'Offer declined by '.$rider->name.' (offer #'.$offerId.'). Still open for other drivers.',
            'created_at' => now(),
        ]);

        $this->alertStaffOfDecline($rider, $delivery);
    }

    /** WhatsApp to the staff number in DELIVERY_STAFF_ALERT_PHONE. A failed alert never blocks dispatch. */
    private function alertStaffOfDecline(Rider $rider, Delivery $delivery): void
    {
        $staffPhone = (string) env('DELIVERY_STAFF_ALERT_PHONE', '');
        if ($staffPhone === '') {
            return;
        }

        try {
            $whatsapp = app(WhatsAppService::class)->forBranch((int) $delivery->branch_id);
            if (! $whatsapp->enabled()) {
                return;
            }
            $link = rtrim((string) env('DELIVERY_OPS_URL', 'https://erp.thayar.in/admin/delivery/dispatch'), '/')
                .'?delivery='.$delivery->id;
            $whatsapp->sendText($staffPhone, 'Offer declined: order #'.$delivery->order_id.' by '.$rider->name
                .'. The delivery is still open. Assign a driver here: '.$link);
        } catch (Throwable $e) {
            Log::warning('Decline staff alert failed.', ['delivery_id' => $delivery->id, 'rider_id' => $rider->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Push to the driver's phone as a data-only message. The driver app draws the notification itself
     * so it can show Accept and Deny buttons and play the alert sound, even when the app is closed.
     */
    private function push(Rider $rider, Delivery $delivery, int $offerId): void
    {
        if (empty($rider->fcm_token)) {
            return; // Driver has not registered a device yet; the app still polls for offers.
        }

        try {
            $message = CloudMessage::withTarget('token', $rider->fcm_token)
                ->withData([
                    'type' => 'delivery_offer',
                    'offer_id' => (string) $offerId,
                    'delivery_id' => (string) $delivery->id,
                    'order_id' => (string) $delivery->order_id,
                    'title' => 'New delivery offer',
                    'body' => 'Order #'.$delivery->order_id.' · '.($delivery->landmark ?: $delivery->address),
                ])
                ->withAndroidConfig(AndroidConfig::fromArray(['priority' => 'high']));

            app('firebase.messaging')->send($message);
        } catch (MessagingException|FirebaseException $e) {
            // A dead or malformed token (uninstalled app, wrong format) is cleared so we stop retrying it.
            if ($e instanceof InvalidMessage || $e instanceof NotFound) {
                $rider->update(['fcm_token' => null]);
            }
            \Illuminate\Support\Facades\Log::warning('Delivery offer push failed.', ['rider_id' => $rider->id, 'delivery_id' => $delivery->id, 'error' => $e->getMessage()]);
        }
    }
}
