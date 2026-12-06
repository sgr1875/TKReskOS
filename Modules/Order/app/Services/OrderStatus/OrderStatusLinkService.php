<?php

namespace Modules\Order\Services\OrderStatus;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Public, unguessable links to an order's live status page. The token is random, so the order number
 * alone never opens the page.
 */
final class OrderStatusLinkService
{
    /** How long the status link stays open after an order is picked. */
    public const PICKED_LINK_MINUTES = 3;

    /** Website orders keep their tracking link open for a day after completion (the link carries the bill list). */
    public const WEBSITE_LINK_HOURS = 24;

    /**
     * A link stops working this long after the order was picked. Orders still in progress never expire.
     * Picked orders with no recorded time are treated as expired.
     */
    public static function isExpired(string $status, ?string $pickedAt, ?string $updatedAt, ?string $source = null): bool
    {
        if (! in_array($status, ['served', 'completed'], true)) {
            return false;
        }

        $since = $pickedAt ?? $updatedAt;

        if ($since === null) {
            return true;
        }

        $minutes = $source === 'website' ? self::WEBSITE_LINK_HOURS * 60 : self::PICKED_LINK_MINUTES;

        return now()->greaterThan(Carbon::parse($since)->addMinutes($minutes));
    }

    /**
     * The link for an order, creating its token on first use.
     */
    public function url(int $orderId): string
    {
        return $this->base().'/order-status/'.$this->tokenFor($orderId);
    }

    public function tokenFor(int $orderId): string
    {
        $token = DB::table('orders')->where('id', $orderId)->value('status_token');

        if (is_string($token) && $token !== '') {
            return $token;
        }

        do {
            $token = Str::random(40);
            $taken = DB::table('orders')->where('status_token', $token)->exists();
        } while ($taken);

        DB::table('orders')->where('id', $orderId)->whereNull('status_token')->update(['status_token' => $token]);

        // Another request may have set a token first; use whichever one was stored.
        return (string) DB::table('orders')->where('id', $orderId)->value('status_token');
    }

    /**
     * Address customers reach the page on. Phones can't open localhost, so this is set in WhatsApp settings.
     */
    private function base(): string
    {
        $configured = trim((string) setting('services.notifications.whatsapp.public_base_url', ''));

        return rtrim($configured !== '' ? $configured : (string) config('app.url'), '/');
    }
}
