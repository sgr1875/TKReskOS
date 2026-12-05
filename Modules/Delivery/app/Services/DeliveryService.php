<?php

namespace Modules\Delivery\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Delivery;
use Modules\Delivery\Models\DeliveryEvent;
use Modules\Delivery\Models\Rider;
use Modules\Order\Listeners\SendWebsiteOrderCompletedWhatsApp;
use Modules\Order\Services\OrderStatus\OrderStatusLinkService;
use Modules\Sms\Services\WhatsApp\WhatsAppService;
use Throwable;

/**
 * Delivery lifecycle: pending -> assigned -> picked_up -> delivered, or cancelled before delivery.
 * Every change is written to delivery_events so the history can be audited.
 */
class DeliveryService
{
    private const TOKEN_TTL_HOURS = 12;

    public function __construct(private FinancialsService $financials) {}

    /** Allowed next states from each state. Delivered and cancelled are final. */
    private const TRANSITIONS = [
        Delivery::PENDING => [Delivery::ASSIGNED, Delivery::CANCELLED],
        Delivery::ASSIGNED => [Delivery::PENDING, Delivery::PICKED_UP, Delivery::CANCELLED],
        Delivery::PICKED_UP => [Delivery::DELIVERED, Delivery::CANCELLED, Delivery::FAILED],
        Delivery::FAILED => [Delivery::RETURNED],
        Delivery::DELIVERED => [],
        Delivery::CANCELLED => [],
        Delivery::RETURNED => [],
    ];

    /** Create a pending delivery for an order. Called by the order flows (WhatsApp, online, customer app, POS). */
    public function open(array $data, ?string $actor = null): Delivery
    {
        $delivery = Delivery::create([
            'branch_id' => (int) $data['branch_id'],
            'order_id' => (int) $data['order_id'],
            'source' => $data['source'],
            'status' => Delivery::PENDING,
            'customer_name' => $data['customer_name'] ?? null,
            'customer_phone' => $data['customer_phone'] ?? null,
            'address' => $data['address'],
            'landmark' => $data['landmark'] ?? null,
            'order_total' => $data['order_total'] ?? 0,
            'delivery_fee' => $data['delivery_fee'] ?? 0,
            'is_cod' => (bool) ($data['is_cod'] ?? false),
            'notes' => $data['notes'] ?? null,
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
        ]);
        $this->log($delivery, Delivery::PENDING, $actor, 'Created from '.$delivery->source);

        return $delivery->refresh();
    }

    public function assign(Delivery $delivery, Rider $rider, ?string $actor = null): Delivery
    {
        if ($delivery->paused_at !== null) {
            throw ValidationException::withMessages(['status' => 'This delivery is paused. Resume it before assigning a driver.']);
        }
        if ($rider->branch_id !== $delivery->branch_id || ! $rider->is_active) {
            throw ValidationException::withMessages(['rider_id' => 'Rider is not available for this branch.']);
        }
        $this->assertCanMove($delivery, Delivery::ASSIGNED);

        $delivery->update(['rider_id' => $rider->id, 'status' => Delivery::ASSIGNED, 'assigned_at' => now()]);
        DispatchService::withdrawOffers($delivery->id);
        $this->log($delivery, Delivery::ASSIGNED, $actor, 'Assigned to '.$rider->name);

        return $delivery->refresh();
    }

    /**
     * Move to a new status. Cash on delivery needs the amount collected when the order is delivered.
     */
    public function move(Delivery $delivery, string $to, ?string $actor = null, ?float $codCollected = null, ?string $note = null): Delivery
    {
        $this->assertCanMove($delivery, $to);
        if ($to === Delivery::CANCELLED) {
            DispatchService::withdrawOffers($delivery->id);
        }

        $updates = ['status' => $to];
        if ($to === Delivery::PICKED_UP) {
            $updates['picked_up_at'] = now();
        }
        if ($to === Delivery::DELIVERED) {
            $updates['delivered_at'] = now();
            if ($delivery->is_cod) {
                if ($codCollected === null || $codCollected < 0) {
                    throw ValidationException::withMessages(['cod_collected' => 'Enter the cash collected for this order.']);
                }
                $updates['cod_collected'] = round($codCollected, 2);
            }
        }
        if ($to === Delivery::CANCELLED) {
            $updates['cancelled_at'] = now();
        }
        if ($to === Delivery::FAILED) {
            $updates['failure_reason'] = $note ? mb_substr(trim($note), 0, 255) : 'No reason given';
        }
        if ($to === Delivery::PENDING) {
            $updates += ['rider_id' => null, 'assigned_at' => null];
        }

        $delivery->update($updates);
        $this->log($delivery, $to, $actor, $note);

        if ($to === Delivery::DELIVERED) {
            $this->financials->recordDeliveryEarning($delivery->refresh());
        }

        $this->notifyCustomer($delivery->refresh(), $to, $actor, $note);

        return $delivery->refresh();
    }

    /**
     * WhatsApp the customer when a driver picks up, delivers or fails an order. Only driver-made changes
     * (actor "rider:...") notify. Failures are logged and never block the status change.
     */
    private function notifyCustomer(Delivery $delivery, string $to, ?string $actor, ?string $note): void
    {
        if ($actor === null || ! str_starts_with($actor, 'rider:')) {
            return;
        }

        try {
            $order = DB::table('orders')->where('id', $delivery->order_id)->first(['id', 'reference_no', 'notify_whatsapp']);
            $phone = $delivery->customer_phone ?: ($order->notify_whatsapp ?? null);
            if (! $order || ! $phone) {
                return;
            }

            $ref = (string) $order->reference_no;
            $text = match ($to) {
                Delivery::PICKED_UP => "Your order {$ref} is out for delivery. Track it here: "
                    .app(OrderStatusLinkService::class)->url((int) $order->id),
                Delivery::DELIVERED => "Your order {$ref} has been delivered. Thank you for ordering from Thaayar Cafe!",
                Delivery::FAILED => "We could not deliver your order {$ref}."
                    .($note ? " Reason: {$note}." : '').' Our team will contact you.',
                default => null,
            };
            if ($text === null) {
                return;
            }

            $whatsapp = app(WhatsAppService::class)->forBranch((int) $delivery->branch_id);
            if (! $whatsapp->enabled()) {
                return;
            }
            $whatsapp->sendText(SendWebsiteOrderCompletedWhatsApp::whatsappNumber((string) $phone), $text);
        } catch (Throwable $e) {
            Log::warning('Customer delivery WhatsApp failed.', ['delivery_id' => $delivery->id, 'status' => $to, 'error' => $e->getMessage()]);
        }
    }

    /** Hold a delivery: no driver is offered it until it is resumed. Allowed while it is not yet delivered. */
    public function pause(Delivery $delivery, ?string $actor = null, ?string $note = null): Delivery
    {
        if (! in_array($delivery->status, [Delivery::PENDING, Delivery::ASSIGNED, Delivery::PICKED_UP], true)) {
            throw ValidationException::withMessages(['status' => "A delivery that is {$delivery->status} cannot be paused."]);
        }
        if ($delivery->paused_at !== null) {
            throw ValidationException::withMessages(['status' => 'This delivery is already paused.']);
        }

        $delivery->update(['paused_at' => now()]);
        DispatchService::withdrawOffers($delivery->id);
        $this->log($delivery, $delivery->status, $actor, 'Paused'.($note ? ': '.$note : ''));

        return $delivery->refresh();
    }

    public function resume(Delivery $delivery, ?string $actor = null): Delivery
    {
        if ($delivery->paused_at === null) {
            throw ValidationException::withMessages(['status' => 'This delivery is not paused.']);
        }

        $delivery->update(['paused_at' => null]);
        $this->log($delivery, $delivery->status, $actor, 'Resumed');
        if ($delivery->status === Delivery::PENDING) {
            app(DispatchService::class)->broadcast($delivery->refresh());
        }

        return $delivery->refresh();
    }

    /**
     * Send a delivery that was assigned (or waiting) back to the driver pool. Not allowed once picked up.
     */
    public function retry(Delivery $delivery, ?string $actor = null): Delivery
    {
        if (! in_array($delivery->status, [Delivery::PENDING, Delivery::ASSIGNED], true)) {
            throw ValidationException::withMessages(['status' => "A delivery that is {$delivery->status} cannot be sent out again."]);
        }

        DispatchService::withdrawOffers($delivery->id);
        $delivery->update([
            'status' => Delivery::PENDING,
            'rider_id' => null,
            'assigned_at' => null,
            'retry_count' => $delivery->retry_count + 1,
        ]);
        $this->log($delivery, Delivery::PENDING, $actor, 'Sent back to the driver pool (attempt '.$delivery->retry_count.')');

        $fresh = $delivery->refresh();
        if ($fresh->paused_at === null) {
            app(DispatchService::class)->broadcast($fresh);
        }

        return $fresh;
    }

    /** Check a rider's phone and PIN and issue a new access token (replaces any earlier token). */
    public function riderLogin(string $phone, string $pin, ?int $branchId = null): array
    {
        $query = Rider::query()
            ->whereIn('phone', array_unique([$this->canonicalPhone($phone), $this->normalisePhone($phone)]));
        if ($branchId) {
            $query->where('branch_id', $branchId);
        }
        $rider = $query->first();
        if (! $rider || ! Hash::check($pin, $rider->pin_hash)) {
            throw ValidationException::withMessages(['pin' => 'Phone or PIN is not correct.']);
        }
        if (! $rider->isApproved()) {
            throw ValidationException::withMessages(['pin' => $this->notApprovedMessage($rider)]);
        }
        if (! $rider->is_active) {
            throw ValidationException::withMessages(['pin' => 'This driver account is disabled. Please contact the branch.']);
        }

        $token = Str::random(48);
        $rider->update([
            'api_token_hash' => hash('sha256', $token),
            'api_token_expires_at' => now()->addHours(self::TOKEN_TTL_HOURS),
        ]);

        return ['rider' => $rider->refresh(), 'token' => $token, 'expires_at' => $rider->api_token_expires_at->toIso8601String()];
    }

    public function riderForToken(string $token): ?Rider
    {
        if ($token === '') {
            return null;
        }

        return Rider::query()
            ->where('api_token_hash', hash('sha256', $token))
            ->where('is_active', true)
            ->where('onboarding_status', Rider::APPROVED)
            ->where('api_token_expires_at', '>', now())
            ->first();
    }

    /** Token held by a driver who is still signing up (documents to upload or under review). */
    public function applicantForToken(string $token): ?Rider
    {
        if ($token === '') {
            return null;
        }

        return Rider::query()
            ->where('api_token_hash', hash('sha256', $token))
            ->whereIn('onboarding_status', [Rider::DOCUMENTS_PENDING, Rider::PENDING_REVIEW, Rider::REJECTED])
            ->where('api_token_expires_at', '>', now())
            ->first();
    }

    public function normalisePhone(string $phone): string
    {
        return preg_replace('/[^\d+]/', '', $phone) ?? $phone;
    }

    /**
     * Digits only with the country code, so 9876543210, 09876543210 and +91 98765 43210 are one number.
     * Indian numbers are the default.
     */
    public function canonicalPhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return strlen($digits) === 10 ? '91'.$digits : $digits;
    }

    public function notApprovedMessage(Rider $rider): string
    {
        return match ($rider->onboarding_status) {
            Rider::DOCUMENTS_PENDING => 'Finish your sign-up first. Open the driver sign-up page to upload your documents.',
            Rider::PENDING_REVIEW => 'Your documents are being checked. We will message you on WhatsApp once you are approved.',
            Rider::REJECTED => 'Your application was not approved'.($rider->rejection_reason ? ': '.$rider->rejection_reason : '.').' Please contact the branch.',
            default => 'This driver account is not active. Please contact the branch.',
        };
    }

    private function assertCanMove(Delivery $delivery, string $to): void
    {
        $allowed = self::TRANSITIONS[$delivery->status] ?? [];
        if (! in_array($to, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "A delivery that is {$delivery->status} cannot move to {$to}.",
            ]);
        }
    }

    private function log(Delivery $delivery, string $status, ?string $actor, ?string $note): void
    {
        DeliveryEvent::create([
            'delivery_id' => $delivery->id,
            'status' => $status,
            'actor' => $actor ? Str::limit($actor, 60, '') : null,
            'note' => $note,
            'created_at' => now(),
        ]);
    }
}
