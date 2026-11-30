<?php

namespace Modules\Core\Support\Tenancy;

use Illuminate\Support\Facades\Auth;
use Modules\User\Models\User;

/**
 * Resolves the company a request or job operates in.
 *
 * - Signed-in user: the user's company_id (one company per user).
 * - No user (console, queue, seeders): null for reads, meaning no company filter.
 *   Writes without a user fall back to DEFAULT_COMPANY_ID so NOT NULL is satisfied.
 */
final class CurrentCompany
{
    public const DEFAULT_COMPANY_ID = 1;

    public static function enabled(): bool
    {
        return (bool) config('tenancy.enabled', false);
    }

    public static function id(): ?int
    {
        if (! self::enabled()) {
            return null;
        }

        $guard = Auth::guard();

        if (! $guard->hasUser()) {
            return null;
        }

        $user = $guard->user();

        if ($user instanceof User && $user->company_id !== null) {
            return (int) $user->company_id;
        }

        return null;
    }

    public static function idForWrite(): int
    {
        return self::id() ?? self::DEFAULT_COMPANY_ID;
    }
}
