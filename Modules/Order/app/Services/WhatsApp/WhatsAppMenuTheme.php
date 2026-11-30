<?php

namespace Modules\Order\Services\WhatsApp;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Colours of the WhatsApp menu card, per branch. A missing or invalid value uses the default.
 * Colours are "#RRGGBB". Edited on the WhatsApp bot messages page.
 */
class WhatsAppMenuTheme
{
    /** Key => [label, default colour]. Order is the order shown in the editor. */
    public const DEFINITIONS = [
        'header' => ['Header band', '#0E7A3E'],
        'title' => ['Title text', '#FFFFFF'],
        'subtitle' => ['Subtitle text', '#D2F0DC'],
        'accent' => ['Accent stripe and number badges', '#E8590C'],
        'badge_text' => ['Number badge text', '#FFFFFF'],
        'ink' => ['Item name', '#1B2A20'],
        'price' => ['Price', '#0E7A3E'],
        'zebra' => ['Alternate row background', '#F4FAF6'],
        'divider' => ['Row divider line', '#DCE9E0'],
        'muted' => ['Footer text', '#5B6B60'],
    ];

    /** @return array<string, string> Every key, with the branch value or the default. */
    public static function for(int $branchId): array
    {
        $saved = (string) DB::table('wa_menu_themes')->where('branch_id', $branchId)->value('colours');
        $overrides = json_decode($saved, true);
        $overrides = is_array($overrides) ? $overrides : [];

        $out = [];
        foreach (self::DEFINITIONS as $key => [, $default]) {
            $value = $overrides[$key] ?? null;
            $out[$key] = is_string($value) && self::isHex($value) ? strtoupper($value) : $default;
        }

        return $out;
    }

    /** Each check: [text colour key, background colour key or "#FFFFFF", label]. */
    private const CONTRAST_PAIRS = [
        ['ink', '#FFFFFF', 'Item name on a white row'],
        ['ink', 'zebra', 'Item name on an alternate row'],
        ['price', '#FFFFFF', 'Price on a white row'],
        ['price', 'zebra', 'Price on an alternate row'],
        ['muted', '#FFFFFF', 'Footer text'],
        ['title', 'header', 'Title on the header band'],
        ['subtitle', 'header', 'Subtitle on the header band'],
        ['badge_text', 'accent', 'Number badge text'],
    ];

    private const MIN_CONTRAST = 3.0;

    /**
     * Returns a message for each text colour that cannot be read on its background.
     *
     * @param  array<string, string>  $colours  Full colour set (see for()).
     * @return list<string>
     */
    public static function readabilityProblems(array $colours): array
    {
        $problems = [];
        foreach (self::CONTRAST_PAIRS as [$textKey, $background, $label]) {
            $bg = $background === '#FFFFFF' ? '#FFFFFF' : ($colours[$background] ?? '#FFFFFF');
            $ratio = self::contrast($colours[$textKey] ?? '#000000', $bg);
            if ($ratio < self::MIN_CONTRAST) {
                $problems[] = sprintf('%s is hard to read (contrast %.1f:1). Choose a darker or lighter colour.', $label, $ratio);
            }
        }

        return $problems;
    }

    /** WCAG contrast ratio between two hex colours. */
    public static function contrast(string $a, string $b): float
    {
        $l1 = self::luminance($a);
        $l2 = self::luminance($b);

        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        $channels = array_map(static function (string $part): float {
            $c = hexdec($part) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, [substr($hex, 0, 2), substr($hex, 2, 2), substr($hex, 4, 2)]);

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /**
     * Saves the colours that differ from the defaults. A key set to its default is removed.
     * Refuses a set where a text colour cannot be read on its background.
     *
     * @param  array<string, string>  $colours
     */
    public static function save(int $branchId, array $colours): void
    {
        $overrides = [];
        foreach ($colours as $key => $value) {
            if (! array_key_exists($key, self::DEFINITIONS)) {
                throw ValidationException::withMessages(['colours' => ["Unknown colour: {$key}."]]);
            }
            if (! is_string($value) || ! self::isHex($value)) {
                throw ValidationException::withMessages(['colours' => ["{$key} must be a colour like #0E7A3E."]]);
            }
            $hex = strtoupper($value);
            if ($hex !== strtoupper(self::DEFINITIONS[$key][1])) {
                $overrides[$key] = $hex;
            }
        }

        $effective = array_merge(self::defaults(), $overrides);
        $problems = self::readabilityProblems($effective);
        if ($problems !== []) {
            throw ValidationException::withMessages(['colours' => $problems]);
        }

        DB::table('wa_menu_themes')->upsert(
            [['branch_id' => $branchId, 'colours' => json_encode($overrides), 'created_at' => now(), 'updated_at' => now()]],
            ['branch_id'],
            ['colours', 'updated_at'],
        );
    }

    /** @return array<string, string> */
    public static function defaults(): array
    {
        return collect(self::DEFINITIONS)->map(fn ($def) => $def[1])->all();
    }

    private static function isHex(string $value): bool
    {
        return (bool) preg_match('/^#[0-9A-Fa-f]{6}$/', $value);
    }
}
