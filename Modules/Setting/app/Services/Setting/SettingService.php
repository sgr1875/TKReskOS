<?php

namespace Modules\Setting\Services\Setting;

use App\Forkiva;
use Illuminate\Support\Facades\DB;
use Modules\Core\Support\ModuleFeature;
use Modules\Currency\Currency;
use Modules\Currency\Enums\ExchangeService;
use Modules\Media\Models\Media;
use Modules\Pdf\Services\Settings\PdfSettingsManagerInterface;
use Modules\Pos\Enums\PosSound;
use Modules\Pos\Enums\PosSoundAction;
use Modules\Setting\Enums\AutoRefreshMode;
use Modules\Setting\Enums\SettingSection;
use Modules\Setting\Models\Setting;
use Modules\Setting\Repositories\SettingRepository;
use Modules\Support\Country;
use Modules\Support\DateFormats;
use Modules\Support\Enums\Day;
use Modules\Support\Enums\FilesystemDisk;
use Modules\Support\Enums\Frequency;
use Modules\Support\Locale;
use Modules\Support\RTLDetector;
use Modules\Support\TimeFormats;
use Modules\Support\TimeZone;
use Storage;

class SettingService implements SettingServiceInterface
{
    /** {@inheritDoc} */
    public function label(): string
    {
        return __('setting::settings.settings.setting');
    }

    /** {@inheritDoc} */
    public function getModel(): Setting
    {
        return new ($this->model());
    }

    /** {@inheritDoc} */
    public function model(): string
    {
        return Setting::class;
    }

    /** {@inheritDoc} */
    public function getAppSettings(bool $refresh = false): array
    {
        if ($refresh) {
            $this->refreshSettingBinding();
        }

        return [
            'supported_locales' => supportedLocaleKeys(),
            'supported_languages' => supportedLanguages(),
            'locale' => setting('default_locale'),
            'default_time_format' => setting('default_time_format', 'h:i A'),
            'start_of_week' => setting('start_of_week', Day::Sunday->value),
            'end_of_week' => setting('end_of_week', Day::Saturday->value),
            'fallback_locale' => fallbackLocale(),
            'is_rtl' => RTLDetector::detect(),
            'timezone' => setting('default_timezone'),
            'currency' => setting('default_currency'),
            'app_name' => setting('app_name', env('APP_NAME')),
            'logo' => Media::getCacheMedia(setting('logo'))?->url ?: asset('logo.png'),
            // Logo is served by URL ('logo'); the base64 copy was ~580 KB on every page load and is no longer read by the UI.
            'logo_data_base64' => null,
            'favicon' => Media::getCacheMedia(setting('favicon'))?->url ?: asset('logo.png'),
            'default_theme_mode' => (string) setting('default_theme_mode', 'light'),
            'theme_primary_color' => (string) setting('theme_primary_color', '#1E8E4E'),
            'theme_secondary_color' => (string) setting('theme_secondary_color', '#F28C28'),
            'theme_success_color' => (string) setting('theme_success_color', '#2ecc71'),
            'theme_info_color' => (string) setting('theme_info_color', '#03C3EC'),
            'theme_warning_color' => (string) setting('theme_warning_color', '#f1c40f'),
            'theme_error_color' => (string) setting('theme_error_color', '#e74c3c'),
            'theme_dark_primary_color' => (string) setting('theme_dark_primary_color', setting('theme_primary_color', '#5CBF86')),
            'theme_dark_secondary_color' => (string) setting('theme_dark_secondary_color', setting('theme_secondary_color', '#FFB347')),
            'theme_dark_success_color' => (string) setting('theme_dark_success_color', setting('theme_success_color', '#58C39C')),
            'theme_dark_info_color' => (string) setting('theme_dark_info_color', setting('theme_info_color', '#7EB9F0')),
            'theme_dark_warning_color' => (string) setting('theme_dark_warning_color', setting('theme_warning_color', '#F2B24D')),
            'theme_dark_error_color' => (string) setting('theme_dark_error_color', setting('theme_error_color', '#FF7B7B')),
            'pwa_enabled' => (bool) setting('pwa_enabled', false),
            'pwa_name' => (string) setting('pwa_name', setting('app_name', 'Forkiva')),
            'pwa_short_name' => (string) setting('pwa_short_name', setting('app_name', 'Forkiva')),
            'pwa_description' => (string) setting('pwa_description', 'Forkiva restaurant POS and management system.'),
            'pwa_background_color' => (string) setting('pwa_background_color', '#ffffff'),
            'pwa_theme_color' => (string) setting('pwa_theme_color', '#ffffff'),
            'pwa_icon' => Media::getCacheMedia(setting('pwa_icon'))?->url ?: (Media::getCacheMedia(setting('logo'))?->url ?: asset('logo.png')),
            'passkeys_enabled' => (bool) setting('passkeys_enabled', config('passkeys.enabled', true)),
            'two_factor_enabled' => (bool) setting('two_factor_enabled', false),
            'features' => [
                'delivery' => [
                    'enabled' => ModuleFeature::enabled('Delivery'),
                ],
                'accounting' => [
                    'enabled' => ModuleFeature::enabled('Accounting'),
                ],
                'hr' => [
                    'enabled' => ModuleFeature::enabled('Hrms'),
                ],
            ],
        ];
    }

    /** {@inheritDoc} */
    public function refreshSettingBinding(): void
    {
        app()->forgetInstance('setting');
        app()->singleton('setting', fn () => new SettingRepository(Setting::allCached()));
    }

    /** {@inheritDoc} */
    public function getAppSettingsVersion(): string
    {
        $snapshot = Setting::query()
            ->selectRaw('COUNT(*) as total_settings, MAX(updated_at) as latest_updated_at')
            ->first();

        // Enabled modules are part of the version: the feature flags (HRMS, Accounting, Delivery) come from
        // module status, so a module switched on or off must invalidate the browser's cached settings.
        $enabledModules = collect(\Nwidart\Modules\Facades\Module::allEnabled())->keys()->sort()->values()->all();

        return sha1(json_encode([
            'total' => (int) ($snapshot?->total_settings ?? 0),
            'updated_at' => $snapshot?->latest_updated_at,
            'app_version' => Forkiva::$version,
            'locale' => locale(),
            'modules' => $enabledModules,
        ]));
    }

    /** {@inheritDoc} */
    /** Categories in kiosk display order: the saved order first, then the rest in admin order. */
    /** Products with their category, for on/off switches. One row per product (first category). */
    private function kioskItems(): array
    {
        $rows = DB::table('products as p')
            ->join('product_categories as pc', 'pc.product_id', '=', 'p.id')
            ->join('categories as c', 'c.id', '=', 'pc.category_id')
            ->whereNull('p.deleted_at')->whereNull('c.deleted_at')
            ->orderBy('c.order')->orderBy('p.id')
            ->get(['p.id', 'p.name', 'p.is_active', 'c.id as category_id', 'c.name as category_name']);

        // Saved kiosk product sequence (product ids, first = shown first). Unlisted products keep their category order after the listed ones.
        $savedProducts = array_flip(array_map('intval', (array) setting('kiosk_product_order', [])));
        $seen = [];
        $items = [];
        foreach ($rows as $r) {
            if (isset($seen[$r->id])) {
                continue;
            }
            $seen[$r->id] = true;
            $items[] = [
                'id' => (int) $r->id,
                'name' => $this->localText($r->name),
                'is_active' => (bool) $r->is_active,
                'category_id' => (int) $r->category_id,
                'category_name' => $this->localText($r->category_name),
                'sequence' => isset($savedProducts[(int) $r->id]) ? $savedProducts[(int) $r->id] + 1 : null,
            ];
        }

        return collect($items)->sortBy(fn ($i, $k) => $savedProducts[$i['id']] ?? (100000 + $k))->values()->all();
    }

    private function localText(?string $json): string
    {
        $decoded = json_decode((string) $json, true);

        return is_array($decoded) ? (string) ($decoded['en'] ?? reset($decoded)) : (string) $json;
    }

    private function kioskCategories(): array
    {
        $saved = array_flip(array_map('intval', (array) setting('kiosk_category_order', [])));
        $rows = DB::table('categories')->where('company_id', 1)->whereNull('deleted_at')
            ->orderBy('order')->orderBy('id')->get(['id', 'name', 'is_active', 'order']);

        return $rows->sortBy(fn ($r) => $saved[(int) $r->id] ?? (100000 + (int) $r->order))->values()
            ->map(function ($r) use ($saved) {
                $name = json_decode((string) $r->name, true);

                return [
                    'id' => (int) $r->id,
                    'name' => is_array($name) ? (string) ($name['en'] ?? reset($name)) : (string) $r->name,
                    'is_active' => (bool) $r->is_active,
                    // 1-based saved position, or null when the admin has not set one (shown last on the kiosk).
                    'sequence' => isset($saved[(int) $r->id]) ? $saved[(int) $r->id] + 1 : null,
                ];
            })->all();
    }

    public function getSettings(SettingSection $section): array
    {
        $settings = setting();

        return match ($section) {
            SettingSection::General => [
                'supported_countries' => $settings['supported_countries'],
                'default_country' => $settings['default_country'],
                'supported_locales' => $settings['supported_locales'],
                'default_locale' => $settings['default_locale'],
                'default_timezone' => $settings['default_timezone'],
                'default_date_format' => $settings['default_date_format'],
                'default_time_format' => $settings['default_time_format'],
                'start_of_week' => $settings['start_of_week'],
                'end_of_week' => $settings['end_of_week'],
            ],
            SettingSection::TableQrOrdering => [
                'table_qr_ordering_enabled' => $settings['table_qr_ordering_enabled'] ?? false,
                'table_qr_auto_send_to_kitchen' => $settings['table_qr_auto_send_to_kitchen'] ?? true,
                'table_qr_require_guest_count' => $settings['table_qr_require_guest_count'] ?? false,
                'table_qr_allow_order_notes' => $settings['table_qr_allow_order_notes'] ?? true,
                'table_qr_allow_discount_code' => $settings['table_qr_allow_discount_code'] ?? false,
                'table_qr_register_session_strategy' => $settings['table_qr_register_session_strategy'] ?? 'latest_opened',
                'table_qr_cart_expires_minutes' => $settings['table_qr_cart_expires_minutes'] ?? 120,
            ],
            SettingSection::Application => [
                'app_name' => Setting::decodeStoredPayload(
                    Setting::where('key', 'app_name')->first()?->getRawOriginal('payload'),
                    false
                ),
            ],
            SettingSection::Currency => [
                'supported_currencies' => $settings['supported_currencies'],
                'default_currency' => $settings['default_currency'],
                'currency_rate_exchange_service' => $settings['currency_rate_exchange_service'] ?? null,
                'forge_api_key' => $settings['forge_api_key'] ?? null,
                'fixer_access_key' => $settings['fixer_access_key'] ?? null,
                'currency_data_feed_api_key' => $settings['currency_data_feed_api_key'] ?? null,
                'auto_refresh_currency_rates' => $settings['auto_refresh_currency_rates'] ?? false,
                'auto_refresh_currency_rate_frequency' => $settings['auto_refresh_currency_rate_frequency'] ?? null,
            ],
            SettingSection::Filesystem => [
                'default_filesystem_disk' => $settings['default_filesystem_disk'] ?? config('filesystems.default'),
                'default_private_filesystem_disk' => $settings['default_private_filesystem_disk'] ?? config('filesystems.default_private'),
                'filesystem_s3_public_use_path_style_endpoint' => $settings['filesystem_s3_public_use_path_style_endpoint'] ?? $settings['filesystem_s3_use_path_style_endpoint'] ?? null,
                'filesystem_s3_public_url' => $settings['filesystem_s3_public_url'] ?? $settings['filesystem_s3_url'] ?? null,
                'filesystem_s3_public_endpoint' => $settings['filesystem_s3_public_endpoint'] ?? $settings['filesystem_s3_endpoint'] ?? null,
                'filesystem_s3_public_region' => $settings['filesystem_s3_public_region'] ?? $settings['filesystem_s3_region'] ?? null,
                'filesystem_s3_public_bucket' => $settings['filesystem_s3_public_bucket'] ?? $settings['filesystem_s3_bucket'] ?? null,
                'filesystem_s3_private_use_path_style_endpoint' => $settings['filesystem_s3_private_use_path_style_endpoint'] ?? $settings['filesystem_s3_use_path_style_endpoint'] ?? null,
                'filesystem_s3_private_url' => $settings['filesystem_s3_private_url'] ?? $settings['filesystem_s3_url'] ?? null,
                'filesystem_s3_private_endpoint' => $settings['filesystem_s3_private_endpoint'] ?? $settings['filesystem_s3_endpoint'] ?? null,
                'filesystem_s3_private_region' => $settings['filesystem_s3_private_region'] ?? $settings['filesystem_s3_region'] ?? null,
                'filesystem_s3_private_bucket' => $settings['filesystem_s3_private_bucket'] ?? $settings['filesystem_s3_bucket'] ?? null,
                'encryptable' => [
                    'filesystem_s3_public_key' => $settings['filesystem_s3_public_key'] ?? $settings['filesystem_s3_key'] ?? null,
                    'filesystem_s3_public_secret' => $settings['filesystem_s3_public_secret'] ?? $settings['filesystem_s3_secret'] ?? null,
                    'filesystem_s3_private_key' => $settings['filesystem_s3_private_key'] ?? $settings['filesystem_s3_key'] ?? null,
                    'filesystem_s3_private_secret' => $settings['filesystem_s3_private_secret'] ?? $settings['filesystem_s3_secret'] ?? null,
                ],
            ],
            SettingSection::Pdf => app(PdfSettingsManagerInterface::class)->settings(),
            SettingSection::Logo => [
                'logo' => Media::getCacheMedia($settings['logo'] ?? null, true),
                'email_logo' => Media::getCacheMedia($settings['email_logo'] ?? null, true),
                'favicon' => Media::getCacheMedia($settings['favicon'] ?? null, true),
            ],
            SettingSection::Appearance => [
                'default_theme_mode' => $settings['default_theme_mode'] ?? 'light',
                'theme_primary_color' => $settings['theme_primary_color'] ?? '#1E8E4E',
                'theme_secondary_color' => $settings['theme_secondary_color'] ?? '#F28C28',
                'theme_success_color' => $settings['theme_success_color'] ?? '#2ecc71',
                'theme_info_color' => $settings['theme_info_color'] ?? '#03C3EC',
                'theme_warning_color' => $settings['theme_warning_color'] ?? '#f1c40f',
                'theme_error_color' => $settings['theme_error_color'] ?? '#e74c3c',
                'theme_dark_primary_color' => $settings['theme_dark_primary_color'] ?? ($settings['theme_primary_color'] ?? '#5CBF86'),
                'theme_dark_secondary_color' => $settings['theme_dark_secondary_color'] ?? ($settings['theme_secondary_color'] ?? '#FFB347'),
                'theme_dark_success_color' => $settings['theme_dark_success_color'] ?? ($settings['theme_success_color'] ?? '#58C39C'),
                'theme_dark_info_color' => $settings['theme_dark_info_color'] ?? ($settings['theme_info_color'] ?? '#7EB9F0'),
                'theme_dark_warning_color' => $settings['theme_dark_warning_color'] ?? ($settings['theme_warning_color'] ?? '#F2B24D'),
                'theme_dark_error_color' => $settings['theme_dark_error_color'] ?? ($settings['theme_error_color'] ?? '#FF7B7B'),
            ],
            SettingSection::Upi => [
                'upi_simulation_enabled' => (bool) ($settings['kiosk_payment_simulation'] ?? false),
                'upi_payment_mode' => $settings['upi_payment_mode'] ?? 'upi_qr',
                'upi_id' => $settings['upi_id'] ?? '',
                'upi_environment' => $settings['upi_environment'] ?? 'sandbox',
                'upi_client_id' => $settings['upi_client_id'] ?? '',
                'upi_client_version' => $settings['upi_client_version'] ?? '',
                'upi_payee_name' => $settings['upi_payee_name'] ?? '',
                'paytm_mid' => $settings['paytm_mid'] ?? '',
                'paytm_environment' => $settings['paytm_environment'] ?? 'staging',
            ],
            SettingSection::Pos => [
                'service_charge_enabled' => (bool) ($settings['service_charge_enabled'] ?? false),
                'takeaway_packing_flat' => (float) ($settings['takeaway_packing_flat'] ?? 0),
                'pos_invoice_template_id' => $settings['pos_invoice_template_id'] ?? null,
                'customer_display_video' => $settings['customer_display_video'] ?? null,
                'packing_enabled' => (bool) ($settings['packing_enabled'] ?? true),
                'pos_sound_enabled' => $settings['pos_sound_enabled'] ?? true,
                'pos_sound_volume' => $settings['pos_sound_volume'] ?? 65,
                ...collect(PosSoundAction::cases())
                    ->flatMap(fn (PosSoundAction $action) => [
                        "pos_sound_{$action->value}_enabled" => $settings["pos_sound_{$action->value}_enabled"] ?? true,
                        "pos_sound_{$action->value}_sound" => $settings["pos_sound_{$action->value}_sound"] ?? $action->defaultSound()->value,
                    ])->all(),
            ],
            SettingSection::Kitchen => [
                'auto_refresh_enabled' => $settings['auto_refresh_enabled'] ?? false,
                'auto_refresh_mode' => $settings['auto_refresh_mode'] ?? null,
                'auto_refresh_interval' => $settings['auto_refresh_interval'] ?? null,
                'auto_refresh_pause_on_idle' => $settings['auto_refresh_pause_on_idle'] ?? false,
                'auto_refresh_idle_timeout' => $settings['auto_refresh_idle_timeout'] ?? null,
                'kitchen_show_served_orders_enabled' => $settings['kitchen_show_served_orders_enabled'] ?? true,
                'kitchen_show_served_orders_minutes' => $settings['kitchen_show_served_orders_minutes'] ?? 5,
                'kitchen_sound_enabled' => $settings['kitchen_sound_enabled'] ?? true,
                'kitchen_new_order_sound' => $settings['kitchen_new_order_sound'] ?? 'chime',
                'kitchen_order_updated_sound' => $settings['kitchen_order_updated_sound'] ?? 'double_beep',
                'kitchen_sound_volume' => $settings['kitchen_sound_volume'] ?? 70,
                'kitchen_clear_after_close_minutes' => $settings['kitchen_clear_after_close_minutes'] ?? 30,
                'swiggy_prep_minutes' => $settings['swiggy_prep_minutes'] ?? 0,
                'zomato_prep_minutes' => $settings['zomato_prep_minutes'] ?? 0,
                'whatsapp_prep_minutes' => $settings['whatsapp_prep_minutes'] ?? 0,
                'online_prep_minutes' => $settings['online_prep_minutes'] ?? 0,
                'swiggy_prep_enabled' => $settings['swiggy_prep_enabled'] ?? false,
                'zomato_prep_enabled' => $settings['zomato_prep_enabled'] ?? false,
                'whatsapp_prep_enabled' => $settings['whatsapp_prep_enabled'] ?? false,
                'online_prep_enabled' => $settings['online_prep_enabled'] ?? false,
                'website_service_enabled' => $settings['website_service_enabled'] ?? true,
                'swiggy_service_enabled' => $settings['swiggy_service_enabled'] ?? true,
                'zomato_service_enabled' => $settings['zomato_service_enabled'] ?? true,
                'whatsapp_service_enabled' => $settings['whatsapp_service_enabled'] ?? true,
            ],
            SettingSection::Indent => [
                'approval_levels' => \Modules\Indent\Support\ApprovalChain::levels(),
                'approval_permissions' => \Modules\Indent\Support\ApprovalChain::catalog(),
                'permissions' => \Modules\Indent\Support\ApprovalChain::permissionList(),
            ],
            SettingSection::Kiosk => [
                'category_order' => array_values(array_map('intval', (array) setting('kiosk_category_order', []))),
                'kiosk_receipt_template_id' => $settings['kiosk_receipt_template_id'] ?? null,
                'categories' => $this->kioskCategories(),
                'items' => $this->kioskItems(),
                'whatsapp_country_code' => (string) setting('kiosk_whatsapp_country_code', '91'),
                'hours' => (array) setting('kiosk_hours', []),
                'temp_close' => (array) setting('kiosk_temp_close', ['active' => false, 'reason' => '']),
                'temp_close_reasons' => config('kiosk.temp_close_reasons', []),
                'emergency_open' => (bool) setting('kiosk_emergency_open', config('kiosk.emergency_open', false)),
                'frequent_award' => \Modules\Order\Services\Kiosk\KioskFrequentAward::config(),
            ],
            SettingSection::Pwa => [
                'pwa_enabled' => (bool) ($settings['pwa_enabled'] ?? false),
                'pwa_name' => $settings['pwa_name'] ?? 'Forkiva',
                'pwa_short_name' => $settings['pwa_short_name'] ?? 'Forkiva',
                'pwa_icon' => Media::getCacheMedia($settings['pwa_icon'] ?? null, true),
                'pwa_background_color' => $settings['pwa_background_color'] ?? '#ffffff',
                'pwa_theme_color' => $settings['pwa_theme_color'] ?? '#ffffff',
                'pwa_description' => $settings['pwa_description'] ?? null,
            ],
            SettingSection::Passkeys => [
                'passkeys_enabled' => (bool) ($settings['passkeys_enabled'] ?? config('passkeys.enabled', true)),
                'passkeys_relying_party_id' => $settings['passkeys_relying_party_id'] ?? config('passkeys.relying_party_id'),
                'passkeys_allowed_origins' => $settings['passkeys_allowed_origins'] ?? config('passkeys.allowed_origins', []),
                'passkeys_timeout' => (int) ($settings['passkeys_timeout'] ?? config('passkeys.timeout', 60000)),
            ],
            SettingSection::PasswordRecovery => [
                'password_recovery_enabled' => (bool) ($settings['password_recovery_enabled'] ?? true),
                'password_recovery_email_enabled' => (bool) ($settings['password_recovery_email_enabled'] ?? true),
                'password_recovery_sms_enabled' => (bool) ($settings['password_recovery_sms_enabled'] ?? true),
                'password_recovery_whatsapp_enabled' => (bool) ($settings['password_recovery_whatsapp_enabled'] ?? false),
                'providers' => [
                    'email' => filter_var(setting('services.notifications.email.enabled', false), FILTER_VALIDATE_BOOLEAN),
                    'sms' => filter_var(setting('services.notifications.sms.enabled', false), FILTER_VALIDATE_BOOLEAN),
                    'whatsapp' => app(\Modules\Sms\Services\WhatsApp\WhatsAppService::class)->enabled(),
                ],
            ],
            SettingSection::TwoFactor => [
                'two_factor_enabled' => (bool) ($settings['two_factor_enabled'] ?? false),
                'two_factor_authenticator_enabled' => (bool) ($settings['two_factor_authenticator_enabled'] ?? true),
                'two_factor_email_enabled' => (bool) ($settings['two_factor_email_enabled'] ?? false),
                'two_factor_sms_enabled' => (bool) ($settings['two_factor_sms_enabled'] ?? false),
                'two_factor_whatsapp_enabled' => (bool) ($settings['two_factor_whatsapp_enabled'] ?? false),
            ],
        };
    }

    /** {@inheritDoc} */
    public function getMeta(SettingSection $section): array
    {
        return match ($section) {
            SettingSection::General => [
                'countries' => Country::toList(),
                'locales' => Locale::toList(),
                'timezones' => TimeZone::toList(),
                'date_formats' => DateFormats::toList(),
                'time_formats' => TimeFormats::toList(),
                'days' => Day::toArrayTrans(),
            ],
            SettingSection::TableQrOrdering => [
                'table_qr_register_session_strategies' => [
                    [
                        'id' => 'latest_opened',
                        'name' => __('setting::settings.table_qr_session_strategies.latest_opened'),
                    ],
                    [
                        'id' => 'earliest_opened',
                        'name' => __('setting::settings.table_qr_session_strategies.earliest_opened'),
                    ],
                ],
            ],
            SettingSection::Indent => [],
            SettingSection::Kiosk => ['invoice_templates' => $this->invoiceTemplateOptions()],
            SettingSection::Currency => [
                'currencies' => Currency::toList(),
                'frequencies' => Frequency::toArrayTrans(),
                'exchange_services' => ExchangeService::toArrayTrans(),
            ],
            SettingSection::Filesystem => [
                'disks' => FilesystemDisk::toArrayTrans(),
                'private_disks' => [
                    ['id' => 'local', 'name' => __('support::enums.private_filesystem_disks.local')],
                    ['id' => 'public', 'name' => __('support::enums.private_filesystem_disks.public')],
                    ['id' => 's3', 'name' => __('support::enums.private_filesystem_disks.s3')],
                ],
            ],
            SettingSection::Pdf => app(PdfSettingsManagerInterface::class)->meta(),
            SettingSection::Appearance => [
                'theme_modes' => [
                    ['id' => 'light', 'name' => __('admin::navbar.theme_modes.light')],
                    ['id' => 'dark', 'name' => __('admin::navbar.theme_modes.dark')],
                    ['id' => 'system', 'name' => __('admin::navbar.theme_modes.system')],
                ],
            ],
            SettingSection::Pos => [
                'invoice_templates' => $this->invoiceTemplateOptions(),
                // The picker needs the media object for its preview; the saved value is the media id.
                'customer_display_video' => Media::getCacheMedia(setting('customer_display_video'), true),
                'sounds' => collect(PosSound::cases())
                    ->map(fn (PosSound $sound) => [
                        'id' => $sound->value,
                        'name' => __("setting::settings.pos_sounds.{$sound->value}"),
                    ])->all(),
            ],
            SettingSection::Kitchen => [
                'modes' => AutoRefreshMode::toArrayTrans(),
                'sounds' => [
                    ['id' => 'chime', 'name' => __('setting::settings.kitchen_sounds.chime')],
                    ['id' => 'bell', 'name' => __('setting::settings.kitchen_sounds.bell')],
                    ['id' => 'double_beep', 'name' => __('setting::settings.kitchen_sounds.double_beep')],
                    ['id' => 'soft_alert', 'name' => __('setting::settings.kitchen_sounds.soft_alert')],
                ],
            ],
            default => []
        };
    }

    /** {@inheritDoc} */
    public function update(SettingSection $section, array $data): void
    {
        if ($section === SettingSection::Upi) {
            // The UPI switch is stored under the flag the kiosk reads. Secrets are never stored here; they stay in .env.
            $data['kiosk_payment_simulation'] = (bool) ($data['upi_simulation_enabled'] ?? false);
            unset($data['upi_simulation_enabled']);
            setting($data);

            return;
        }

        if ($section === SettingSection::Pos && array_key_exists('service_charge_enabled', $data)) {
            // The service charge is the 10% tax with code SERVICE_10_GLOBAL. Pricing only uses active taxes, so this switch controls it.
            DB::table('taxes')->where('code', 'SERVICE_10_GLOBAL')
                ->update(['is_active' => (bool) $data['service_charge_enabled'], 'updated_at' => now()]);
        }

        if ($section === SettingSection::Indent) {
            // The approval chain: validated against the permission catalog, then saved as one setting.
            setting([\Modules\Indent\Support\ApprovalChain::SETTING_KEY => \Modules\Indent\Support\ApprovalChain::validate($data['approval_levels'] ?? [])]);
            $this->refreshSettingBinding();

            return;
        }

        if ($section === SettingSection::Kiosk) {
            // Kiosk menu order: category ids in display sequence. Categories not listed follow in their admin order.
            // Item on/off uses the product's own active flag, so POS and the kiosk both follow it.
            foreach ((array) ($data['item_status'] ?? []) as $item) {
                DB::table('products')->where('id', (int) $item['id'])
                    ->update(['is_active' => (bool) $item['is_active'], 'updated_at' => now()]);
            }
            // Category on/off uses the category's own active flag, which the kiosk menu also reads.
            foreach ((array) ($data['category_status'] ?? []) as $category) {
                DB::table('categories')->where('id', (int) $category['id'])->where('company_id', 1)
                    ->update(['is_active' => (bool) $category['is_active'], 'updated_at' => now()]);
            }
            // WhatsApp country code for the kiosk takeaway alert. Kept as-is when the request leaves it out.
            $countryCode = array_key_exists('whatsapp_country_code', $data)
                ? preg_replace('/\D+/', '', (string) $data['whatsapp_country_code'])
                : (string) setting('kiosk_whatsapp_country_code', '91');
            // Opening hours per weekday. Kept as-is when the request leaves them out.
            $hours = array_key_exists('hours', $data)
                ? $this->normalizeKioskHours((array) $data['hours'])
                : (array) setting('kiosk_hours', []);
            // Temporary close (kitchen issue etc.). Kept as-is when the request leaves it out.
            $tempClose = array_key_exists('temp_close', $data)
                ? ['active' => (bool) ($data['temp_close']['active'] ?? false), 'reason' => (string) ($data['temp_close']['reason'] ?? '')]
                : (array) setting('kiosk_temp_close', ['active' => false, 'reason' => '']);
            // Urgent opening: kiosk ignores hours and temporary close. Kept as-is when the request leaves it out.
            $emergencyOpen = array_key_exists('emergency_open', $data)
                ? (bool) $data['emergency_open']
                : (bool) setting('kiosk_emergency_open', config('kiosk.emergency_open', false));
            $previousEmergency = (bool) setting('kiosk_emergency_open', config('kiosk.emergency_open', false));
            // A new token whenever the urgent-opening switch flips; open kiosk screens reload when it changes.
            $refreshToken = $emergencyOpen !== $previousEmergency
                ? (string) \Illuminate\Support\Str::uuid()
                : (string) setting('kiosk_refresh_token', '');
            // Switching urgent opening off locks every kiosk (staff PIN again). Switching it on does not.
            $lockEpoch = ($previousEmergency && ! $emergencyOpen)
                ? (string) \Illuminate\Support\Str::uuid()
                : (string) setting('kiosk_lock_epoch', '');
            $data = [
                'kiosk_category_order' => array_values(array_map('intval', $data['category_order'] ?? [])),
                // Product sequence for the kiosk menu. Kept as-is when the request leaves it out.
                'kiosk_product_order' => array_key_exists('product_order', $data)
                    ? array_values(array_map('intval', $data['product_order'] ?? []))
                    : array_values(array_map('intval', (array) setting('kiosk_product_order', []))),
                // Receipt template for the kiosk screen. Empty means the built-in receipt.
                'kiosk_receipt_template_id' => array_key_exists('kiosk_receipt_template_id', $data)
                    ? ($data['kiosk_receipt_template_id'] ? (int) $data['kiosk_receipt_template_id'] : null)
                    : (setting('kiosk_receipt_template_id') ?: null),
                'kiosk_whatsapp_country_code' => $countryCode !== '' ? $countryCode : '91',
                'kiosk_hours' => $hours,
                'kiosk_temp_close' => $tempClose,
                'kiosk_emergency_open' => $emergencyOpen,
                'kiosk_refresh_token' => $refreshToken,
                'kiosk_lock_epoch' => $lockEpoch,
                'kiosk_frequent_award' => array_key_exists('frequent_award', $data)
                    ? \Modules\Order\Services\Kiosk\KioskFrequentAward::normalize((array) $data['frequent_award'])
                    : \Modules\Order\Services\Kiosk\KioskFrequentAward::config(),
            ];
        }

        if ($section === SettingSection::Pdf) {
            app(PdfSettingsManagerInterface::class)->update($data);

            return;
        }

        if ($section === SettingSection::Logo) {
            foreach (['logo', 'email_logo'] as $key) {
                if (! array_key_exists($key, $data) || (int) setting($key) === (int) $data[$key]) {
                    continue;
                }

                $logo = Media::getCacheMedia($data[$key]);
                $disk = Storage::disk(config('filesystems.default_private'));
                if ($logo) {
                    $disk->put($key.'.base64', base64_encode($logo->getContent()));
                } else {
                    $disk->delete($key.'.base64');
                }
                $data[$key.'_mime_type'] = $logo?->mime_type;
            }
        }
        setting($data);
        $this->refreshSettingBinding();
    }

    /**
     * Invoice templates offered on the Kiosk and POS settings pages. Only roll templates (58mm, 80mm) are listed,
     * because receipts print on a roll.
     *
     * @return list<array{id: int, name: string, paper_size: string}>
     */
    private function invoiceTemplateOptions(): array
    {
        return \Modules\Invoice\Models\InvoiceTemplate::query()
            ->whereIn('paper_size', ['58mm', '80mm'])
            ->orderBy('paper_size')->orderBy('name')
            ->get(['id', 'name', 'paper_size'])
            ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'paper_size' => $t->paper_size])
            ->values()
            ->all();
    }

    /**
     * Kiosk opening hours for each weekday. A day that is not closed but lacks a time is saved as closed.
     *
     * @param  array<string, array{closed?: bool, open?: ?string, close?: ?string}>  $hours
     * @return array<string, array{closed: bool, open: ?string, close: ?string}>
     */
    private function normalizeKioskHours(array $hours): array
    {
        $out = [];
        foreach (['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as $day) {
            $row = (array) ($hours[$day] ?? []);
            $open = $row['open'] ?? null;
            $close = $row['close'] ?? null;
            $closed = (bool) ($row['closed'] ?? false) || ! $open || ! $close;

            $out[$day] = [
                'closed' => $closed,
                'open' => $closed ? null : $open,
                'close' => $closed ? null : $close,
            ];
        }

        return $out;
    }
}
