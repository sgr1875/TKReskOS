<?php

namespace Modules\Order\Services\WhatsApp;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * UPI payment QR for a WhatsApp order: a plain UPI link for the bill amount, rendered as a PNG and sent
 * to the customer with the branch's "payment_qr" message text. The payee comes from WHATSAPP_UPI_ID and
 * WHATSAPP_UPI_NAME. This is a static UPI QR; payment is confirmed by staff until a gateway is connected.
 */
class WhatsAppPaymentQr
{
    public static function upiLink(float $amount, string $reference): string
    {
        $upiId = (string) config('order.whatsapp_orders.upi_id', '');
        $name = (string) config('order.whatsapp_orders.upi_name', '');

        return 'upi://pay?pa='.rawurlencode($upiId)
            .'&pn='.rawurlencode($name)
            .'&am='.number_format($amount, 2, '.', '')
            .'&cu=INR&tn='.rawurlencode($reference);
    }

    /**
     * Renders the UPI link as a PNG. Bacon's encoder builds the QR matrix and GD draws it, because the
     * PNG back-ends of the installed QR packages need Imagick, which this PHP does not have.
     */
    public static function png(string $upi, int $scale = 12, int $quiet = 4): string
    {
        $qr = Encoder::encode($upi, ErrorCorrectionLevel::forBits(1))->getMatrix();
        $modules = $qr->getWidth();
        $size = ($modules + $quiet * 2) * $scale;

        $img = imagecreatetruecolor($size, $size);
        $white = imagecolorallocate($img, 255, 255, 255);
        $black = imagecolorallocate($img, 0, 0, 0);
        imagefilledrectangle($img, 0, 0, $size, $size, $white);

        for ($y = 0; $y < $modules; $y++) {
            for ($x = 0; $x < $modules; $x++) {
                if ($qr->get($x, $y) === 1) {
                    $px = ($x + $quiet) * $scale;
                    $py = ($y + $quiet) * $scale;
                    imagefilledrectangle($img, $px, $py, $px + $scale - 1, $py + $scale - 1, $black);
                }
            }
        }

        ob_start();
        imagepng($img);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    /**
     * Sends the QR image with the branch's bill text. Failures are logged and never block the order.
     */
    public static function send(int $branchId, string $phone, string $reference, float $amount): void
    {
        if ((string) config('order.whatsapp_orders.upi_id', '') === '') {
            Log::info('WhatsApp bill QR skipped: WHATSAPP_UPI_ID is not set.', ['reference' => $reference]);

            return;
        }

        try {
            $upi = self::upiLink($amount, $reference);
            $caption = WhatsAppTemplates::render($branchId, 'payment_qr', [
                'reference' => $reference,
                'total' => number_format($amount, 2),
                'payee' => (string) config('order.whatsapp_orders.upi_name', ''),
            ]);

            $base = rtrim((string) setting('services.notifications.whatsapp.evolution.base_url', ''), '/');
            $key = (string) setting('services.notifications.whatsapp.evolution.api_key', '');
            $instance = (string) DB::table('branches')->where('id', $branchId)->value('whatsapp_instance_name');

            $response = Http::withHeaders(['apikey' => $key])->acceptJson()->timeout(60)
                ->post($base.'/message/sendMedia/'.rawurlencode($instance), [
                    'number' => $phone,
                    'mediatype' => 'image',
                    'mimetype' => 'image/png',
                    'caption' => $caption,
                    'fileName' => 'bill-qr-'.$reference.'.png',
                    'media' => base64_encode(self::png($upi)),
                ]);

            if ($response->failed()) {
                Log::warning('WhatsApp bill QR send failed.', ['reference' => $reference, 'status' => $response->status()]);
            }
        } catch (Throwable $e) {
            Log::warning('WhatsApp bill QR failed.', ['reference' => $reference, 'error' => $e->getMessage()]);
        }
    }
}
