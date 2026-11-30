<?php

namespace Modules\Sms\Services\Evolution;

use Illuminate\Support\Facades\Cache;
use Modules\Setting\Models\Setting;
use Modules\Setting\Services\Setting\SettingServiceInterface;

/**
 * Reads and saves the WhatsApp (Evolution) workspace settings. Keys keep the names WhatsAppService reads.
 * API keys and tokens are stored encrypted, and are never returned to the browser, only a "set" flag.
 */
final class EvolutionSettingsService
{
    private const PREFIX = 'services.notifications.whatsapp.';

    /** Request field => stored key, for values that are not secret. */
    private const PLAIN = [
        'enabled' => 'enabled',
        'provider' => 'provider',
        'base_url' => 'evolution.base_url',
        'public_base_url' => 'public_base_url',
        'instance_name' => 'evolution.instance_name',
        'phone_number_id' => 'meta_cloud.phone_number_id',
        'template_name' => 'meta_cloud.template_name',
        'payment_template_name' => 'meta_cloud.payment_template_name',
        'template_language' => 'meta_cloud.template_language',
        'api_version' => 'meta_cloud.api_version',
    ];

    /** Request field => stored key, for secrets. Blank means "keep the saved value". */
    private const SECRET = [
        'api_key' => 'evolution.api_key',
        'access_token' => 'meta_cloud.access_token',
    ];

    /**
     * @return array<string, mixed>
     */
    public function values(): array
    {
        return [
            'enabled' => (bool) setting(self::PREFIX.'enabled', false),
            'provider' => (string) setting(self::PREFIX.'provider', 'evolution'),
            'base_url' => (string) setting(self::PREFIX.'evolution.base_url', ''),
            'public_base_url' => (string) setting(self::PREFIX.'public_base_url', ''),
            'instance_name' => (string) setting(self::PREFIX.'evolution.instance_name', ''),
            'api_key_set' => $this->isSet('evolution.api_key'),
            'phone_number_id' => (string) setting(self::PREFIX.'meta_cloud.phone_number_id', ''),
            'access_token_set' => $this->isSet('meta_cloud.access_token'),
            'template_name' => (string) setting(self::PREFIX.'meta_cloud.template_name', ''),
            'payment_template_name' => (string) setting(self::PREFIX.'meta_cloud.payment_template_name', ''),
            'template_language' => (string) setting(self::PREFIX.'meta_cloud.template_language', 'en'),
            'api_version' => (string) setting(self::PREFIX.'meta_cloud.api_version', 'v21.0'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data  validated request fields
     */
    public function save(array $data): void
    {
        foreach (self::PLAIN as $field => $key) {
            if (array_key_exists($field, $data)) {
                $value = is_bool($data[$field]) ? $data[$field] : (string) ($data[$field] ?? '');
                Setting::set(self::PREFIX.$key, $value);
            }
        }

        foreach (self::SECRET as $field => $key) {
            if (! empty($data[$field])) {
                Setting::setEncryptableSettings([self::PREFIX.$key => (string) $data[$field]]);
            }
        }

        self::refreshCache();
    }

    /**
     * Writes bypass SettingService, so drop the cached settings list and rebuild the request binding,
     * otherwise setting() keeps returning the values from before the save.
     */
    public static function refreshCache(): void
    {
        Cache::tags('settings')->flush();
        app(SettingServiceInterface::class)->refreshSettingBinding();
    }

    private function isSet(string $key): bool
    {
        return (string) setting(self::PREFIX.$key, '') !== '';
    }
}
