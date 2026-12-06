<?php

namespace Modules\Order\Services\WhatsApp;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Order\Enums\OrderPaymentStatus;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Services\Order\OrderServiceInterface;
use Throwable;

/**
 * Payment step for WhatsApp orders.
 *
 * A static UPI QR cannot tell the app that money arrived. So the customer sends the UPI reference (UTR,
 * 12 digits) to the bot, and a manager checks the bank or UPI app and confirms the order. When the
 * branch's "release on payment" switch is on, confirming also sends the order to the kitchen. Automatic
 * confirmation from PhonePe or Paytm replaces the manual step later, through the same confirm() method.
 */
class WhatsAppPayments
{
    public const AWAITING = 'awaiting';

    public const REFERENCE_RECEIVED = 'reference_received';

    public const PAID = 'paid';

    /** Strips spaces, hyphens and other separators. Returns the 12-digit UTR or null. */
    public static function normalizeReference(string $text): ?string
    {
        $digits = preg_replace('/\D+/', '', $text) ?? '';
        $compact = preg_replace('/[\s\-_.\/]+/', '', $text) ?? '';

        return preg_match('/^\d{12}$/', $compact) ? $digits : null;
    }

    /** Creates the awaiting payment for a placed order. Safe to call twice. */
    public static function awaiting(int $orderId, int $branchId, string $phone, float $amount): void
    {
        DB::table('wa_payments')->insertOrIgnore([
            'order_id' => $orderId,
            'branch_id' => $branchId,
            'phone' => $phone,
            'amount' => $amount,
            'status' => self::AWAITING,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Records the reference the customer sent for their newest unpaid order.
     * Returns the order reference it was attached to, or null when no order is waiting for payment.
     */
    public static function attachReference(int $branchId, string $phone, string $reference): ?string
    {
        $payment = DB::table('wa_payments')
            ->where('branch_id', $branchId)->where('phone', $phone)
            ->whereIn('status', [self::AWAITING, self::REFERENCE_RECEIVED])
            ->orderByDesc('id')->first();
        if ($payment === null) {
            return null;
        }

        DB::table('wa_payments')->where('id', $payment->id)->update([
            'status' => self::REFERENCE_RECEIVED,
            'reference' => $reference,
            'reference_at' => now(),
            'updated_at' => now(),
        ]);

        return (string) DB::table('orders')->where('id', $payment->order_id)->value('reference_no');
    }

    public static function releaseOnPayment(int $branchId): bool
    {
        return (bool) DB::table('wa_payment_settings')->where('branch_id', $branchId)->value('release_on_payment');
    }

    /**
     * Marks the order paid. A staff member or a verified gateway call uses this. Sends the order to the
     * kitchen when the branch switch is on and the order is still waiting.
     *
     * @return array{status: string, sent_to_kitchen: bool}
     */
    public static function confirm(int $orderId, ?int $userId): array
    {
        $payment = DB::table('wa_payments')->where('order_id', $orderId)->first();
        if ($payment === null) {
            return ['status' => 'not_found', 'sent_to_kitchen' => false];
        }
        if ($payment->status === self::PAID) {
            return ['status' => self::PAID, 'sent_to_kitchen' => false];
        }

        // A cancelled order can never be paid: cancelling sets both the order and the payment to cancelled.
        $current = DB::table('orders')->where('id', $orderId)->value('status');
        if ($payment->status === 'cancelled' || $current === OrderStatus::Cancelled->value) {
            return ['status' => 'cancelled', 'sent_to_kitchen' => false];
        }

        DB::table('wa_payments')->where('id', $payment->id)->update([
            'status' => self::PAID,
            'paid_at' => now(),
            'confirmed_by' => $userId,
            'updated_at' => now(),
        ]);

        DB::table('orders')->where('id', $orderId)->update(['payment_status' => OrderPaymentStatus::Paid->value]);

        $sent = false;
        $order = DB::table('orders')->where('id', $orderId)->first(['status']);
        if (self::releaseOnPayment((int) $payment->branch_id) && $order?->status === 'confirmed') {
            try {
                app(OrderServiceInterface::class)->moveToNextStatus($orderId);
                $sent = true;
            } catch (Throwable $e) {
                Log::warning('WhatsApp payment confirmed but kitchen release failed.', ['order_id' => $orderId, 'error' => $e->getMessage()]);
            }
        }

        return ['status' => self::PAID, 'sent_to_kitchen' => $sent];
    }
}
