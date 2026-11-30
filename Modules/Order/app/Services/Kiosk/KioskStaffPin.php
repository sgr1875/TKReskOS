<?php

namespace Modules\Order\Services\Kiosk;

use DomainException;
use Illuminate\Support\Facades\Hash;
use Modules\Setting\Models\Setting;

/**
 * Staff PIN that unlocks a kiosk (kiosk platform: tablet PWA, ADR-0002).
 *
 * - The PIN is stored only as a bcrypt hash in settings. It is never returned or logged.
 * - Five wrong attempts lock the kiosk for 15 minutes.
 * - A correct PIN resets the failure count.
 */
final class KioskStaffPin
{
    public const HASH_KEY = 'kiosk_staff_pin_hash';

    public const FAILS_KEY = 'kiosk_staff_pin_failures';

    public const LOCKED_UNTIL_KEY = 'kiosk_staff_pin_locked_until';

    public const MAX_FAILURES = 5;

    public const LOCK_MINUTES = 15;

    /** The admin user who set the PIN. Kiosk sessions are opened on their behalf. */
    public const ACTOR_KEY = 'kiosk_staff_pin_actor_id';

    public function set(string $pin, ?int $actorId = null): void
    {
        if (! preg_match('/^\d{4,8}$/', $pin)) {
            throw new DomainException('The PIN must be 4 to 8 digits.');
        }

        Setting::set(self::HASH_KEY, Hash::make($pin));
        Setting::set(self::ACTOR_KEY, $actorId);
        Setting::set(self::FAILS_KEY, 0);
        Setting::set(self::LOCKED_UNTIL_KEY, null);
    }

    public function isSet(): bool
    {
        return is_string(Setting::get(self::HASH_KEY)) && Setting::get(self::HASH_KEY) !== '';
    }

    /**
     * @return bool true when the PIN is correct
     */
    public function verify(string $pin): bool
    {
        if (! $this->isSet()) {
            throw new DomainException('No kiosk PIN is set yet. Ask an admin to set one.');
        }

        $lockedUntil = Setting::get(self::LOCKED_UNTIL_KEY);
        if ($lockedUntil && now()->lt(\Illuminate\Support\Carbon::parse($lockedUntil))) {
            throw new DomainException('The kiosk is locked after too many wrong PINs. Try again later.');
        }

        if (Hash::check($pin, (string) Setting::get(self::HASH_KEY))) {
            Setting::set(self::FAILS_KEY, 0);
            Setting::set(self::LOCKED_UNTIL_KEY, null);

            return true;
        }

        $fails = ((int) Setting::get(self::FAILS_KEY, 0)) + 1;
        Setting::set(self::FAILS_KEY, $fails);

        if ($fails >= self::MAX_FAILURES) {
            Setting::set(self::LOCKED_UNTIL_KEY, now()->addMinutes(self::LOCK_MINUTES)->toIso8601String());
            Setting::set(self::FAILS_KEY, 0);
        }

        return false;
    }
}
