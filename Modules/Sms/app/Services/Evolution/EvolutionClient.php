<?php

namespace Modules\Sms\Services\Evolution;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Evolution API v2 management calls: create an instance, get its pairing QR, read its state, log it out.
 * Sending messages is in WhatsAppService.
 */
final class EvolutionClient
{
    public function __construct(
        private string $baseUrl,
        private string $apiKey,
    ) {}

    /**
     * Client from the saved Evolution settings. Throws when the server URL or key is missing.
     */
    public static function fromSettings(): self
    {
        $baseUrl = (string) setting('services.notifications.whatsapp.evolution.base_url', '');
        $apiKey = (string) setting('services.notifications.whatsapp.evolution.api_key', '');

        if ($baseUrl === '' || $apiKey === '') {
            throw new RuntimeException('Evolution API is not configured. Add the server URL and API key in the WhatsApp (Evolution) workspace.');
        }

        return new self($baseUrl, $apiKey);
    }

    /**
     * @return array<string, mixed>
     */
    public function createInstance(string $name): array
    {
        $response = $this->client()->post($this->url('instance/create'), [
            'instanceName' => $name,
            'qrcode' => true,
            'integration' => 'WHATSAPP-BAILEYS',
        ]);

        $this->assertOk($response, 'Instance could not be created');

        return $response->json() ?? [];
    }

    /**
     * Pairing QR (base64 image) and pairing code for the instance.
     *
     * @return array<string, mixed>
     */
    public function connect(string $name): array
    {
        $response = $this->client()->get($this->url('instance/connect/'.rawurlencode($name)));

        $this->assertOk($response, 'QR code could not be fetched');

        return $response->json() ?? [];
    }

    /**
     * open, connecting, close or unknown.
     */
    public function state(string $name): string
    {
        $response = $this->client()->get($this->url('instance/connectionState/'.rawurlencode($name)));

        $this->assertOk($response, 'Connection state could not be read');

        return (string) ($response->json('instance.state') ?? 'unknown');
    }

    public function logout(string $name): void
    {
        $response = $this->client()->delete($this->url('instance/logout/'.rawurlencode($name)));

        $this->assertOk($response, 'Instance could not be logged out');
    }

    private function client(): PendingRequest
    {
        return Http::withHeaders(['apikey' => $this->apiKey])->acceptJson()->timeout(20);
    }

    private function url(string $path): string
    {
        return rtrim($this->baseUrl, '/').'/'.$path;
    }

    private function assertOk(Response $response, string $message): void
    {
        if (! $response->failed()) {
            return;
        }

        $detail = $response->json('response.message') ?? $response->json('message');
        $text = is_array($detail) ? implode(' ', array_map('strval', $detail)) : (is_string($detail) ? $detail : '');

        // The key is never echoed back, so the provider text is safe to show.
        throw new RuntimeException($message.' (HTTP '.$response->status().')'.($text !== '' ? ': '.$text : '.'));
    }
}
