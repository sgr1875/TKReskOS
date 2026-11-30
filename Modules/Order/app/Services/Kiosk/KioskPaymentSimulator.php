<?php

namespace Modules\Order\Services\Kiosk;

use DomainException;
use Illuminate\Support\Facades\Auth;
use Modules\Order\Models\Order;
use Modules\Order\Services\OrderPayment\OrderPaymentServiceInterface;
use Modules\Payment\Enums\PaymentMode;
use Modules\Setting\Models\Setting;
use Modules\User\Models\User;

/**
 * SIMULATED UPI payment for kiosk testing. It stands in for PhonePe until credentials exist.
 *
 * - Off unless setting kiosk_payment_simulation is true. Default off.
 * - The payment is stored as method mobile_wallet with a transaction id starting SIM-UPI-,
 *   so it can be filtered out of real reporting. The app's payment list has no UPI method yet.
 * - Real payment confirmation (webhook or status poll) replaces this and must not be used
 *   on live for real customers until ADR-0003 open items are closed.
 */
final class KioskPaymentSimulator
{
    public const SETTING = 'kiosk_payment_simulation';

    public const METHOD = 'mobile_wallet';

    public const REFERENCE_PREFIX = 'SIM-UPI-';

    public function __construct(private OrderPaymentServiceInterface $payments) {}

    public function enabled(): bool
    {
        return (bool) Setting::get(self::SETTING, false);
    }

    /** UPI ID + dynamic QR mode is on and a UPI ID is saved. */
    public function upiQrEnabled(): bool
    {
        return Setting::get('upi_payment_mode', 'upi_qr') === 'upi_qr'
            && trim((string) Setting::get('upi_id', '')) !== '';
    }

    /** The kiosk can take an order: simulation, or UPI ID QR. */
    public function ready(): bool
    {
        return $this->enabled() || $this->upiQrEnabled();
    }

    /**
     * Records a payment made by the customer through a QR for a UPI ID. Staff enter the
     * customer's UPI transaction ID (UTR) as proof. Stored as method mobile_wallet with reference UTR-<utr>.
     */
    public function markPaidByUpiQr(Order $order, int $registerId, int $sessionId, string $utr): void
    {
        if (! $this->upiQrEnabled()) {
            throw new DomainException('UPI ID QR payment is not set up.');
        }
        if (! preg_match('/^[A-Za-z0-9]{6,30}$/', $utr)) {
            throw new DomainException('Enter the UPI transaction ID (UTR) from the customer\'s app, 6 to 30 letters or digits.');
        }

        $this->storeFull($order, $registerId, $sessionId, 'UTR-'.$utr);
    }

    public function markPaid(Order $order, int $registerId, int $sessionId): void
    {
        if (! $this->enabled()) {
            throw new DomainException('Simulated kiosk payment is off.');
        }

        $this->storeFull($order, $registerId, $sessionId, self::REFERENCE_PREFIX.$order->reference_no);
    }

    private function storeFull(Order $order, int $registerId, int $sessionId, string $reference): void
    {
        $due = (float) $order->getRawOriginal('due_amount');
        if ($due <= 0) {
            throw new DomainException('This order has nothing left to pay.');
        }

        $owner = User::query()->withoutGlobalScopes()->find(
            (int) Setting::get(KioskStaffPin::ACTOR_KEY)
        );
        if (! $owner) {
            throw new DomainException('The kiosk PIN owner no longer exists.');
        }
        Auth::guard()->setUser($owner);

        $this->payments->storePayment($order->id, [
            'payments' => [[
                'method' => self::METHOD,
                'amount' => $due,
                'transaction_id' => $reference,
            ]],
            'payment_mode' => PaymentMode::Full->value,
            'with_print' => false,
            'register_id' => $registerId,
            'session_id' => $sessionId,
        ]);
    }
}
