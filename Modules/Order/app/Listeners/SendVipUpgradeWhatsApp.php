<?php

namespace Modules\Order\Listeners;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Order\Services\WhatsApp\VipUpgradeImage;
use Modules\Sms\Services\WhatsApp\WhatsAppService;
use Modules\User\Models\User;
use Modules\User\Events\CustomerBecameVip;
use Throwable;

/**
 * Sends the VIP upgrade picture and congratulations to the customer on WhatsApp, after the change is committed.
 * Failures are logged and never block the admin screen.
 */
class SendVipUpgradeWhatsApp
{
    private const COUNTRY_CODE = '91';

    public function handle(CustomerBecameVip $event): void
    {
        // Send only once the VIP change is committed, so a rolled-back save never messages the customer.
        DB::afterCommit(fn () => $this->send($event->customer));
    }

    private function send(User $customer): void
    {
        $number = $this->whatsappNumber((string) $customer->phone, (string) $customer->phone_country_iso_code);
        if ($number === null) {
            Log::info('VIP upgrade WhatsApp skipped: customer has no usable phone.', ['customer_id' => $customer->id]);

            return;
        }

        $whatsapp = app(WhatsAppService::class);
        if (! $whatsapp->enabled()) {
            return;
        }

        try {
            $whatsapp->sendImage($number, VipUpgradeImage::jpeg(), self::caption($customer->name));
        } catch (Throwable $e) {
            Log::warning('VIP upgrade WhatsApp failed.', ['customer_id' => $customer->id, 'error' => $e->getMessage()]);
        }
    }

    public static function caption(?string $name): string
    {
        $first = trim(explode(' ', trim((string) $name))[0] ?? '');
        $greeting = $first !== '' && ! str_starts_with($first, 'WhatsApp') ? "Hi *{$first}*! 👋" : 'Hi there! 👋';

        return implode("\n", [
            '👑 *Congratulations, you have been upgraded to VIP!*',
            '',
            $greeting,
            'Thank you for being a loyal guest at *Thayar Café*. You are now one of our VIP customers.',
            '',
            '🙏 We look forward to serving you again.',
        ]);
    }

    /** Digits with country code, or null. Indian 10-digit national numbers get the kiosk country code. */
    private function whatsappNumber(string $phone, string $iso): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) === 10) {
            $code = preg_replace('/\D+/', '', (string) setting('kiosk_whatsapp_country_code', self::COUNTRY_CODE)) ?: self::COUNTRY_CODE;
            $digits = ($iso === '' || strtoupper($iso) === 'IN' ? $code : '').$digits;
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : null;
    }
}
