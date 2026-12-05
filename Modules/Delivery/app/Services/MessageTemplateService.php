<?php

namespace Modules\Delivery\Services;

use Modules\Delivery\Models\DeliveryMessageTemplate;

/**
 * WhatsApp messages sent to drivers. Each message has a built-in default, which staff can replace in the
 * Drivers page with the WYSIWYG editor. The editor stores HTML; WhatsApp cannot show HTML, so the text is
 * converted to WhatsApp formatting (*bold*, _italic_, ~strike~, bullets) when it is sent.
 *
 * Variable values passed to render() must already be HTML-safe. Use e() for anything typed by a person.
 */
class MessageTemplateService
{
    /**
     * @return array<string, array{label: string, description: string, variables: array<string, string>, default: string, sample: array<string, string>}>
     */
    public function definitions(): array
    {
        return [
            'shift_summary' => [
                'label' => 'Shift summary',
                'description' => 'Sent when a driver goes off duty: shift numbers, targets, tier and encouragement.',
                'variables' => [
                    'name' => 'Driver first name',
                    'orders' => 'Orders completed this shift',
                    'earned' => 'Shift earnings, e.g. Rs 120.00',
                    'cash_line' => 'Cash collected line (empty when none)',
                    'targets' => 'Daily, weekly and monthly progress lines',
                    'tier_change' => 'Promotion or demotion line (empty when none)',
                    'tier' => 'Current tier',
                    'encouragement' => 'Next step to the target',
                ],
                'default' => '<p>🛵 <b>Thayar Shift Summary</b><br>Hi {{name}} 👋 Thanks for riding with us today!</p>'
                    .'<p>━━━━━━━━━━━━━━━</p>'
                    .'<p>📦 <b>This shift</b><br>🧾 Orders: <b>{{orders}}</b><br>💰 Earned: <b>{{earned}}</b>{{cash_line}}</p>'
                    .'<p>🎯 <b>Targets</b><br>{{targets}}</p>'
                    .'<p>━━━━━━━━━━━━━━━</p>'
                    .'<p>{{tier_change}}{{tier}}<br>💪 {{encouragement}}</p>'
                    .'<p><i>See you on the next shift!</i> 🚀</p>',
                'sample' => [
                    'name' => 'Arun',
                    'orders' => '3',
                    'earned' => 'Rs 120.00',
                    'cash_line' => '<br>💵 Cash collected: <b>Rs 450.00</b>',
                    'targets' => '📅 Today: 🟩🟩🟩⬜⬜⬜⬜⬜⬜⬜ <b>3/5</b><br>🎁 Rs 50 at target<br>📆 This week: 🟩🟩⬜⬜⬜⬜⬜⬜⬜⬜ <b>8/20</b><br>🎁 Rs 300 at target',
                    'tier_change' => '',
                    'tier' => '🥈 <b>Tier:</b> Silver Rider Partner',
                    'encouragement' => '5 more deliveries today to hit your target for Rs 50 bonus.',
                ],
            ],
            'signup_code' => [
                'label' => 'Sign-up code',
                'description' => 'The 6-digit code a new driver enters to verify their phone number.',
                'variables' => ['code' => '6-digit code', 'minutes' => 'Minutes until the code expires'],
                'default' => '<p>🔐 <b>Thayar driver sign-up</b></p>'
                    .'<p>Your verification code is <b>{{code}}</b></p>'
                    .'<p>It expires in {{minutes}} minutes. Never share this code with anyone.</p>',
                'sample' => ['code' => '482913', 'minutes' => '10'],
            ],
            'pin_reset_code' => [
                'label' => 'PIN reset code',
                'description' => 'Sent when a driver asks to reset their PIN.',
                'variables' => ['code' => '6-digit code', 'minutes' => 'Minutes until the code expires'],
                'default' => '<p>🔑 <b>Thayar PIN reset</b></p>'
                    .'<p>Your code is <b>{{code}}</b></p>'
                    .'<p>It expires in {{minutes}} minutes. If you did not ask for this, ignore this message.</p>',
                'sample' => ['code' => '482913', 'minutes' => '10'],
            ],
            'application_approved' => [
                'label' => 'Application approved',
                'description' => 'Sent when the branch approves a new driver.',
                'variables' => ['name' => 'Driver first name'],
                'default' => '<p>🎉 <b>You are approved, {{name}}!</b></p>'
                    .'<p>Welcome to the Thayar driver team 🛵</p>'
                    .'<p>Open the driver app and sign in with your phone and PIN to start receiving orders.</p>',
                'sample' => ['name' => 'Arun'],
            ],
            'application_rejected' => [
                'label' => 'Application not approved',
                'description' => 'Sent when the branch rejects an application, with the reason.',
                'variables' => ['name' => 'Driver first name', 'reason' => 'Reason typed by staff'],
                'default' => '<p>⚠️ <b>Your application was not approved</b></p>'
                    .'<p>Reason: {{reason}}</p>'
                    .'<p>Please contact the branch, or open the sign-up page to upload your documents again.</p>',
                'sample' => ['name' => 'Arun', 'reason' => 'Licence photo is blurred'],
            ],
        ];
    }

    public function keys(): array
    {
        return array_keys($this->definitions());
    }

    public function isKnown(string $key): bool
    {
        return array_key_exists($key, $this->definitions());
    }

    /** The HTML used for this message: the saved version if there is one, otherwise the default. */
    public function body(string $key): string
    {
        $saved = DeliveryMessageTemplate::query()->where('key', $key)->value('body');

        return is_string($saved) && $saved !== '' ? $saved : $this->definitions()[$key]['default'];
    }

    public function isCustomised(string $key): bool
    {
        return DeliveryMessageTemplate::query()->where('key', $key)->exists();
    }

    /** WhatsApp text for a message. Values must already be HTML-safe. */
    public function render(string $key, array $values): string
    {
        return $this->toWhatsapp($this->fill($this->body($key), $values));
    }

    /** Preview an unsaved body with the sample values for that message. */
    public function preview(string $key, string $html): string
    {
        $sample = $this->definitions()[$key]['sample'] ?? [];

        return $this->toWhatsapp($this->fill($html, $sample));
    }

    public function save(string $key, string $html): void
    {
        DeliveryMessageTemplate::query()->updateOrCreate(['key' => $key], ['body' => $html]);
    }

    public function reset(string $key): void
    {
        DeliveryMessageTemplate::query()->where('key', $key)->delete();
    }

    private function fill(string $html, array $values): string
    {
        return preg_replace_callback('/\{\{\s*(\w+)\s*\}\}/', fn (array $m) => (string) ($values[$m[1]] ?? ''), $html) ?? $html;
    }

    /**
     * Convert the editor's HTML into WhatsApp text. Block elements become line breaks, bold, italic and
     * strikethrough become WhatsApp markers, list items become bullets, and any other tag is removed.
     */
    public function toWhatsapp(string $html): string
    {
        $text = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $html) ?? '';
        // Line breaks in the source are only layout; real breaks come from the tags below.
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;

        $text = preg_replace('#<br\s*/?>#i', "\n", $text) ?? $text;
        $text = preg_replace('#</p\s*>#i', "\n\n", $text) ?? $text;
        $text = preg_replace('#</(div|h[1-6]|blockquote)\s*>#i', "\n", $text) ?? $text;
        $text = preg_replace('#<li\b[^>]*>#i', "\n• ", $text) ?? $text;
        $text = preg_replace('#</(ul|ol)\s*>#i', "\n", $text) ?? $text;

        $text = $this->wrap($text, '#<(b|strong)\b[^>]*>(.*?)</\1\s*>#is', '*');
        $text = $this->wrap($text, '#<(i|em)\b[^>]*>(.*?)</\1\s*>#is', '_');
        $text = $this->wrap($text, '#<(s|strike|del)\b[^>]*>(.*?)</\1\s*>#is', '~');

        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);

        $text = preg_replace('/[ \t]*\n[ \t]*/', "\n", $text) ?? $text;
        $text = preg_replace('/ {2,}/', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return trim($text);
    }

    /** Wrap the text of each matching element in a WhatsApp marker, leaving the markers outside any spaces. */
    private function wrap(string $text, string $pattern, string $marker): string
    {
        return preg_replace_callback($pattern, function (array $m) use ($marker) {
            $inner = trim(strip_tags($m[2]));

            return $inner === '' ? '' : $marker.$inner.$marker;
        }, $text) ?? $text;
    }
}
