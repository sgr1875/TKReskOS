<?php

namespace Modules\Order\Services\KitchenFire;

use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\ImmutableAuditLoggerInterface;
use Modules\Order\Enums\OrderPaymentStatus;
use Modules\Order\Models\Order;
use Modules\User\Models\User;

/**
 * Releases a pay-first order to the kitchen before payment (FIRE-001 override).
 *
 * Rules:
 * - The actor needs admin.orders.update_status.
 * - A reason of at least 10 characters is required.
 * - Only orders that the fire policy is holding can be released (pay-first type, not yet paid).
 * - Every release is written to the immutable audit log with the before and after state.
 */
final class KitchenFireOverride
{
    public const PERMISSION = 'admin.orders.update_status';

    public const MIN_REASON_LENGTH = 10;

    public function __construct(private ImmutableAuditLoggerInterface $audit) {}

    public function release(Order $order, User $actor, string $reason): Order
    {
        if (! $actor->can(self::PERMISSION)) {
            throw new DomainException('You are not allowed to release orders to the kitchen before payment.');
        }

        $reason = trim($reason);

        if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
            throw new DomainException('Give a reason of at least '.self::MIN_REASON_LENGTH.' characters.');
        }

        return DB::transaction(function () use ($order, $actor, $reason) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->getKey());

            if (! Order::payFirstTypes()->contains($locked->type?->value ?? $locked->type)) {
                throw new DomainException('This order is not a pay-first order, so no release is needed.');
            }

            if ($locked->payment_status === OrderPaymentStatus::Paid) {
                throw new DomainException('This order is already paid.');
            }

            if ($locked->kitchen_fire_override_at !== null) {
                throw new DomainException('This order was already released to the kitchen.');
            }

            $before = ['kitchen_fire_override_at' => null];

            $locked->forceFill([
                'kitchen_fire_override_at' => now(),
                'kitchen_fire_override_by' => $actor->getKey(),
                'kitchen_fire_override_reason' => $reason,
            ])->save();

            $this->audit->record(
                action: 'kitchen.fire_override',
                reason: $reason,
                actorId: $actor->getKey(),
                subject: $locked,
                branchId: $locked->branch_id,
                before: $before,
                after: ['kitchen_fire_override_at' => $locked->kitchen_fire_override_at?->toISOString()],
                metadata: ['payment_status' => $locked->payment_status?->value ?? (string) $locked->payment_status],
            );

            return $locked;
        });
    }
}
