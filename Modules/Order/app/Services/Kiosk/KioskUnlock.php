<?php

namespace Modules\Order\Services\Kiosk;

use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Pos\Enums\PosSessionStatus;
use Modules\Pos\Models\PosRegister;
use Modules\Pos\Models\PosSession;
use Modules\Pos\Services\PosSession\PosSessionServiceInterface;
use Modules\Setting\Models\Setting;

/**
 * Unlocks a kiosk with the staff PIN and makes sure its dedicated register has an open session.
 *
 * The kiosk has no login, so the session is opened on behalf of the admin who set the PIN
 * (Auth::onceUsingId for this call only). The register is separate from the counter registers.
 */
final class KioskUnlock
{
    public const REGISTER_KEY = 'kiosk_pos_register_id';

    public const REGISTER_CODE = 'KIOSK';

    public function __construct(
        private KioskStaffPin $pin,
        private PosSessionServiceInterface $sessions,
    ) {}

    /**
     * @return array{session_id: int, register_id: int}
     */
    public function unlock(int $branchId, string $pin): array
    {
        if (! $this->pin->verify($pin)) {
            throw new DomainException('Wrong PIN.');
        }

        $actorId = Setting::get(KioskStaffPin::ACTOR_KEY);
        if (! $actorId) {
            throw new DomainException('The kiosk PIN has no admin owner. Set the PIN again as an admin.');
        }

        $actor = (int) $actorId;

        return DB::transaction(function () use ($branchId, $actor) {
            $register = $this->register($branchId);

            $open = PosSession::query()
                ->withoutGlobalScopes()
                ->where('branch_id', $branchId)
                ->where('pos_register_id', $register->id)
                ->where('status', PosSessionStatus::Open)
                ->first();

            if ($open) {
                return ['session_id' => (int) $open->id, 'register_id' => (int) $register->id];
            }

            $owner = \Modules\User\Models\User::query()->withoutGlobalScopes()->find($actor);
            if (! $owner) {
                throw new DomainException('The admin who owns the kiosk PIN no longer exists.');
            }

            // Only for this request: the session opener is recorded as the PIN owner.
            Auth::guard()->setUser($owner);

            $session = $this->sessions->open([
                'branch_id' => $branchId,
                'pos_register_id' => $register->id,
                'opening_float' => 0,
                'notes' => 'Opened by kiosk unlock',
            ]);

            return ['session_id' => (int) $session->id, 'register_id' => (int) $register->id];
        });
    }

    /**
     * Open or reuse the kiosk session for a branch. Callers must have verified the staff PIN.
     *
     * @return array{session_id: int, register_id: int}
     */
    public function sessionForBranch(int $branchId): array
    {
        $actorId = Setting::get(KioskStaffPin::ACTOR_KEY);
        if (! $actorId) {
            throw new DomainException('The kiosk PIN has no admin owner.');
        }

        $actor = (int) $actorId;

        return DB::transaction(function () use ($branchId, $actor) {
            $register = $this->register($branchId);

            $open = PosSession::query()
                ->withoutGlobalScopes()
                ->where('branch_id', $branchId)
                ->where('pos_register_id', $register->id)
                ->where('status', PosSessionStatus::Open)
                ->first();

            if ($open) {
                return ['session_id' => (int) $open->id, 'register_id' => (int) $register->id];
            }

            $owner = \Modules\User\Models\User::query()->withoutGlobalScopes()->find($actor);
            if (! $owner) {
                throw new DomainException('The admin who owns the kiosk PIN no longer exists.');
            }
            Auth::guard()->setUser($owner);

            $session = $this->sessions->open([
                'branch_id' => $branchId,
                'pos_register_id' => $register->id,
                'opening_float' => 0,
                'notes' => 'Opened by kiosk',
            ]);

            return ['session_id' => (int) $session->id, 'register_id' => (int) $register->id];
        });
    }

    private function register(int $branchId): PosRegister
    {
        $id = Setting::get(self::REGISTER_KEY);

        if ($id) {
            $register = PosRegister::query()->withoutGlobalScopes()->find($id);
            if ($register && (int) $register->branch_id === $branchId) {
                return $register;
            }
        }

        $register = PosRegister::query()->withoutGlobalScopes()->create([
            'name' => 'Kiosk',
            'code' => self::REGISTER_CODE,
            'note' => 'Dedicated register for the self-order kiosk',
            'branch_id' => $branchId,
            'is_active' => true,
        ]);

        Setting::set(self::REGISTER_KEY, $register->id);

        return $register;
    }
}
