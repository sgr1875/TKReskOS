<?php

namespace Modules\User\Services\PasswordRecovery;

class PasswordRecoveryConfiguration
{
    /**
     * Return recovery methods allowed by both feature and delivery settings.
     *
     * @return list<'email'|'sms'|'whatsapp'>
     */
    public function channels(): array
    {
        if (! filter_var(setting('password_recovery_enabled', true), FILTER_VALIDATE_BOOLEAN)) {
            return [];
        }

        return array_values(
            array_filter(['email', 'sms', 'whatsapp'],
                fn (string $channel): bool => filter_var(setting("password_recovery_{$channel}_enabled", true),
                    FILTER_VALIDATE_BOOLEAN
                )
                && $this->providerEnabled($channel)
            ));
    }

    /**
     * Whether the delivery service for a channel is switched on.
     */
    public function providerEnabled(string $channel): bool
    {
        if ($channel === 'whatsapp') {
            return app(\Modules\Sms\Services\WhatsApp\WhatsAppService::class)->enabled();
        }

        return filter_var(setting("services.notifications.$channel.enabled", false), FILTER_VALIDATE_BOOLEAN);
    }
}
