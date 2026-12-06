<?php

namespace Modules\Setting\Support;

/**
 * Master on/off per online ordering channel (Settings > Kitchen). When a channel is off, new orders from
 * it are rejected with a "closed" message. Channels default to open, so existing behaviour is unchanged
 * until a switch is turned off.
 */
final class OnlineChannelAvailability
{
    /** Channel key => setting key. Channel keys match the Order module's source names. */
    public const SETTINGS = [
        'website' => 'website_service_enabled',
        'swiggy' => 'swiggy_service_enabled',
        'zomato' => 'zomato_service_enabled',
        'whatsapp' => 'whatsapp_service_enabled',
    ];

    public const CLOSED_MESSAGE = 'Sorry, online ordering is closed right now. Please try again later.';

    public static function isOpen(string $channel): bool
    {
        $key = self::SETTINGS[$channel] ?? null;
        if ($key === null) {
            return true;
        }

        return filter_var(setting($key, true), FILTER_VALIDATE_BOOLEAN);
    }
}
