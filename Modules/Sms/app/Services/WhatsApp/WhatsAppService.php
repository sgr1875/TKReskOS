<?php

namespace Modules\Sms\Services\WhatsApp;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Modules\Sms\Enums\WhatsAppProvider;
use RuntimeException;

/**
 * WhatsApp messages through one of two providers, chosen in Services > Notifications > WhatsApp:
 *  - Evolution API: self-hosted gateway, sends free text.
 *  - Meta WhatsApp Cloud API: official. Messages started by the business need an approved template.
 *
 * Only two kinds of message are sent: the takeaway "ready for pickup" alert and the payment-received note.
 * Each branch can use its own Evolution instance (one WhatsApp number). See forBranch().
 *
 * Settings are read from services.notifications.whatsapp.*. Pass $settings in tests to skip them.
 */
class WhatsAppService
{
    private const BASE = 'services.notifications.whatsapp';

    private const GRAPH = 'https://graph.facebook.com';

    private ?string $instanceOverride = null;

    /**
     * @param  array<string, mixed>|null  $settings
     */
    public function __construct(private ?array $settings = null) {}

    public function enabled(): bool
    {
        return (bool) $this->value('enabled', false);
    }

    public function provider(): WhatsAppProvider
    {
        return WhatsAppProvider::tryFrom((string) $this->value('provider', WhatsAppProvider::Evolution->value))
            ?? WhatsAppProvider::Evolution;
    }

    /**
     * A copy that sends from the branch's own Evolution instance. Branches without one use the shared instance.
     */
    public function forBranch(int $branchId): self
    {
        $instance = DB::table('branches')->where('id', $branchId)->value('whatsapp_instance_name');

        $copy = clone $this;
        $copy->instanceOverride = is_string($instance) && $instance !== '' ? $instance : null;

        return $copy;
    }

    /**
     * Takeaway "ready for pickup" alert.
     *
     * @return array<string, mixed>
     */
    public function sendOrderReady(string $number, string $reference, ?string $trackUrl = null): array
    {
        $to = $this->normalizeNumber($number);

        return match ($this->provider()) {
            WhatsAppProvider::Evolution => $this->sendText($to, self::readyMessage($reference, $trackUrl)),

            WhatsAppProvider::MetaCloud => $this->sendTemplate(
                $to,
                (string) $this->value('meta_cloud.template_name', ''),
                (string) $this->value('meta_cloud.template_language', 'en'),
                [$reference],
            ),
        };
    }

    /**
     * Payment received for a takeaway order, with the amount paid.
     *
     * @return array<string, mixed>
     */
    public function sendPaymentReceived(string $number, string $reference, string $amount, ?string $trackUrl = null): array
    {
        $to = $this->normalizeNumber($number);

        return match ($this->provider()) {
            WhatsAppProvider::Evolution => $this->sendText(
                $to,
                self::paymentMessage($reference, $amount, withReceipt: false, trackUrl: $trackUrl),
            ),
            WhatsAppProvider::MetaCloud => $this->sendTemplate(
                $to,
                (string) $this->value('meta_cloud.payment_template_name', ''),
                (string) $this->value('meta_cloud.template_language', 'en'),
                [$reference, $amount],
            ),
        };
    }

    /**
     * PDF document (for example the takeaway receipt) with a caption, through Evolution API.
     * Meta needs an approved template with a document header for this, so it is not sent here.
     *
     * @return array<string, mixed>
     */
    public function sendDocument(string $number, string $pdf, string $fileName, string $caption): array
    {
        if ($this->provider() !== WhatsAppProvider::Evolution) {
            throw new RuntimeException('Receipt attachments are sent through Evolution API only.');
        }

        $response = $this->evolutionClient()->post(
            $this->evolutionUrl('message/sendMedia/'.$this->evolutionInstance()),
            [
                'number' => $this->normalizeNumber($number),
                'mediatype' => 'document',
                'mimetype' => 'application/pdf',
                'caption' => $caption,
                'media' => base64_encode($pdf),
                'fileName' => $fileName,
            ],
        );

        $this->assertOk($response, 'WhatsApp receipt was not sent');

        return $response->json() ?? [];
    }

    /**
     * Payment-received text, one detail per line with an emoji. Used as the text note and as the receipt caption.
     */
    public static function paymentMessage(string $reference, string $amount, bool $withReceipt, ?string $trackUrl = null): string
    {
        $lines = [
            '✅ *Payment received*',
            '🧾 Order: '.$reference,
            '💰 Amount: '.$amount,
            '🥡 Type: Takeaway',
            $withReceipt ? '📎 Receipt: attached' : null,
            $trackUrl !== null ? '🔗 Track live: '.$trackUrl : null,
            '🙏 Thank you for your order!',
        ];

        return implode("\n", array_filter($lines, fn (?string $line) => $line !== null));
    }

    /**
     * Takeaway ready-for-pickup text, one detail per line with an emoji.
     */
    public static function readyMessage(string $reference, ?string $trackUrl = null): string
    {
        $lines = [
            '🛍️ *Your order is ready*',
            '🧾 Takeaway order '.$reference.' is ready',
            '📍 Please collect it at the counter.',
            $trackUrl !== null ? '🔗 Track live: '.$trackUrl : null,
            '🙏 Thank you!',
        ];

        return implode("\n", array_filter($lines, fn (?string $line) => $line !== null));
    }

    /**
     * Image with a caption (Evolution only). Sent as base64 so WhatsApp does not need to fetch the URL.
     *
     * @return array<string, mixed>
     */
    public function sendImage(string $number, string $jpegBytes, string $caption): array
    {
        $response = $this->evolutionClient()->post(
            $this->evolutionUrl('message/sendMedia/'.$this->evolutionInstance()),
            [
                'number' => $this->normalizeNumber($number),
                'mediatype' => 'image',
                'mimetype' => 'image/jpeg',
                'caption' => $caption,
                'media' => base64_encode($jpegBytes),
                'fileName' => 'VIP_Upgrade.jpg',
            ],
        );

        $this->assertOk($response, 'WhatsApp image was not sent');

        return $response->json() ?? [];
    }

    /**
     * Free text through Evolution API.
     *
     * @return array<string, mixed>
     */
    public function sendText(string $number, string $text): array
    {
        $response = $this->evolutionClient()->post(
            $this->evolutionUrl('message/sendText/'.$this->evolutionInstance()),
            ['number' => $this->normalizeNumber($number), 'text' => $text],
        );

        $this->assertOk($response, 'WhatsApp message was not sent');

        return $response->json() ?? [];
    }

    /**
     * Approved template through the Meta Cloud API. $params fill the body variables in order.
     *
     * @param  list<string>  $params
     * @return array<string, mixed>
     */
    public function sendTemplate(string $number, string $template, string $language, array $params): array
    {
        if ($template === '') {
            throw new RuntimeException('WhatsApp template name is not set in Services.');
        }

        $response = $this->metaClient()->post($this->metaUrl($this->metaPhoneNumberId().'/messages'), [
            'messaging_product' => 'whatsapp',
            'to' => $this->normalizeNumber($number),
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => $language],
                'components' => [[
                    'type' => 'body',
                    'parameters' => array_map(fn (string $p) => ['type' => 'text', 'text' => $p], $params),
                ]],
            ],
        ]);

        $this->assertOk($response, 'WhatsApp message was not sent');

        return $response->json() ?? [];
    }

    /**
     * Connection state. Evolution: open, connecting or close. Meta: open when the phone number is readable.
     */
    public function connectionState(): string
    {
        if ($this->provider() === WhatsAppProvider::MetaCloud) {
            $response = $this->metaClient()->get($this->metaUrl($this->metaPhoneNumberId()), [
                'fields' => 'display_phone_number,verified_name',
            ]);

            $this->assertOk($response, 'WhatsApp status could not be read');

            return 'open';
        }

        $response = $this->evolutionClient()->get($this->evolutionUrl('instance/connectionState/'.$this->evolutionInstance()));

        $this->assertOk($response, 'WhatsApp status could not be read');

        return (string) ($response->json('instance.state') ?? 'unknown');
    }

    /**
     * Digits only, with country code. Neither provider accepts a plus sign or spaces.
     */
    public function normalizeNumber(string $number): string
    {
        $digits = preg_replace('/\D+/', '', $number) ?? '';

        if (strlen($digits) < 8 || strlen($digits) > 15) {
            throw new InvalidArgumentException('Enter the number with country code, for example 919876543210.');
        }

        return $digits;
    }

    /**
     * Whether the number has a WhatsApp account, checked by Evolution. Returns null when the check is not
     * available (provider not Evolution, not enabled, bad number, or the request fails), so the caller can
     * show nothing rather than a wrong answer.
     */
    public function isOnWhatsApp(string $number): ?bool
    {
        if (! $this->enabled() || $this->provider() !== WhatsAppProvider::Evolution) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $number) ?? '';
        if (strlen($digits) === 10) {
            $digits = '91'.$digits;
        }
        if (strlen($digits) < 8 || strlen($digits) > 15) {
            return null;
        }

        try {
            $response = $this->evolutionClient()->post(
                $this->evolutionUrl('chat/whatsappNumbers/'.$this->evolutionInstance()),
                ['numbers' => [$digits]],
            );
            $row = $response->successful() ? ($response->json()[0] ?? null) : null;

            return is_array($row) && array_key_exists('exists', $row) ? (bool) $row['exists'] : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Display name WhatsApp shows for a number (Evolution only). Returns null when unknown or on any error,
     * so callers can fall back to the number.
     */
    public function contactName(string $number): ?string
    {
        if ($this->provider() !== WhatsAppProvider::Evolution) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $number) ?? '';
        if (strlen($digits) < 8 || strlen($digits) > 15) {
            return null;
        }

        try {
            $response = $this->evolutionClient()->post(
                $this->evolutionUrl('chat/findContacts/'.$this->evolutionInstance()),
                ['where' => ['remoteJid' => $digits.'@s.whatsapp.net']],
            );
            if ($response->successful()) {
                foreach ((array) ($response->json() ?? []) as $row) {
                    $name = trim((string) ($row['pushName'] ?? ''));
                    if ($name !== '') {
                        return $name;
                    }
                }
            }

            $response = $this->evolutionClient()->post(
                $this->evolutionUrl('chat/fetchProfile/'.$this->evolutionInstance()),
                ['number' => $digits],
            );
            if ($response->successful()) {
                $name = trim((string) ($response->json('name') ?? ''));

                return $name !== '' ? $name : null;
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    private function evolutionClient(): PendingRequest
    {
        $key = (string) $this->value('evolution.api_key', '');

        if ($key === '' || (string) $this->value('evolution.base_url', '') === '') {
            throw new RuntimeException('WhatsApp (Evolution API) is not configured. Add the server URL and API key in Services.');
        }

        return Http::withHeaders(['apikey' => $key])->acceptJson()->timeout(15);
    }

    private function evolutionInstance(): string
    {
        $instance = $this->instanceOverride ?? (string) $this->value('evolution.instance_name', '');

        if ($instance === '') {
            throw new RuntimeException('Evolution instance name is not set for this branch or in Services.');
        }

        return rawurlencode($instance);
    }

    private function evolutionUrl(string $path): string
    {
        return rtrim((string) $this->value('evolution.base_url', ''), '/').'/'.$path;
    }

    private function metaClient(): PendingRequest
    {
        $token = (string) $this->value('meta_cloud.access_token', '');

        if ($token === '' || $this->metaPhoneNumberId() === '') {
            throw new RuntimeException('WhatsApp (Meta Cloud API) is not configured. Add the access token and phone number ID in Services.');
        }

        return Http::withToken($token)->acceptJson()->timeout(15);
    }

    private function metaPhoneNumberId(): string
    {
        return (string) $this->value('meta_cloud.phone_number_id', '');
    }

    private function metaUrl(string $path): string
    {
        $version = (string) $this->value('meta_cloud.api_version', 'v21.0');

        return self::GRAPH.'/'.$version.'/'.$path;
    }

    private function assertOk(Response $response, string $message): void
    {
        if (! $response->failed()) {
            return;
        }

        // Provider error text is safe to show; it never echoes the key or token.
        // Evolution nests validation errors under response.message as a list of lists.
        $detail = $response->json('error.message')
            ?? $response->json('response.message')
            ?? $response->json('message');
        if (is_array($detail)) {
            $detail = implode('; ', array_map(
                fn ($d) => is_array($d) ? implode(', ', array_filter($d, 'is_string')) : (string) $d,
                $detail,
            ));
        }

        throw new RuntimeException(
            $message.' (HTTP '.$response->status().')'.(is_string($detail) && $detail !== '' ? ': '.$detail : '.'),
        );
    }

    private function value(string $field, mixed $default): mixed
    {
        if ($this->settings !== null) {
            return $this->settings[$field] ?? $default;
        }

        return setting(self::BASE.'.'.$field, $default);
    }
}
