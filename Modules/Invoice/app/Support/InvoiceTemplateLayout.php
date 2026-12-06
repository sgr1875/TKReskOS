<?php

namespace Modules\Invoice\Support;

use Modules\Invoice\Enums\InvoicePaperSize;

/**
 * Block layout for invoice templates. A4 blocks are positioned in millimetres from the top-left corner of the page;
 * thermal rolls (58mm, 80mm) stack their blocks in print order.
 *
 * Custom text blocks (custom_1 .. custom_8) carry a title and a body, so the owner can print extra details such as
 * bank account information on any template.
 */
final class InvoiceTemplateLayout
{
    public const PAGE_WIDTH = 210;

    public const PAGE_HEIGHT = 297;

    public const MIN_SIZE = 5;

    public const MIN_FONT = 0.6;

    public const MAX_FONT = 1.8;

    public const CUSTOM_PREFIX = 'custom_';

    public const MAX_CUSTOM_BLOCKS = 8;

    public const TITLE_MAX = 80;

    public const BODY_MAX = 2000;

    /**
     * Built-in A4 block keys, in the order the editor lists them. Each key is rendered by one block in the PDF view.
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::defaults());
    }

    /**
     * Every key a template may carry for a paper size: the built-in blocks plus the custom slots.
     *
     * @return list<string>
     */
    public static function allKeys(InvoicePaperSize $paper): array
    {
        return [...self::keysFor($paper), ...self::customKeys()];
    }

    /**
     * @return list<string>
     */
    public static function customKeys(): array
    {
        $keys = [];
        for ($i = 1; $i <= self::MAX_CUSTOM_BLOCKS; $i++) {
            $keys[] = self::CUSTOM_PREFIX.$i;
        }

        return $keys;
    }

    public static function isCustom(string $key): bool
    {
        return str_starts_with($key, self::CUSTOM_PREFIX);
    }

    /**
     * Default placement, matching the built-in invoice layout as closely as a block grid allows.
     *
     * @return array<string, array{x: float, y: float, w: float, h: float}>
     */
    public static function defaults(): array
    {
        return [
            'logo' => ['x' => 12, 'y' => 12, 'w' => 24, 'h' => 24],
            'brand' => ['x' => 40, 'y' => 12, 'w' => 95, 'h' => 20],
            'title' => ['x' => 140, 'y' => 12, 'w' => 58, 'h' => 20],
            'meta' => ['x' => 12, 'y' => 42, 'w' => 186, 'h' => 14],
            'seller' => ['x' => 12, 'y' => 62, 'w' => 85, 'h' => 36],
            'buyer' => ['x' => 102, 'y' => 62, 'w' => 60, 'h' => 36],
            'qr' => ['x' => 170, 'y' => 62, 'w' => 28, 'h' => 28],
            'items' => ['x' => 12, 'y' => 108, 'w' => 186, 'h' => 100],
            'payment' => ['x' => 12, 'y' => 222, 'w' => 90, 'h' => 40],
            'totals' => ['x' => 110, 'y' => 222, 'w' => 88, 'h' => 50],
            'footer' => ['x' => 12, 'y' => 280, 'w' => 186, 'h' => 8],
        ];
    }

    /**
     * Placement for a custom block that has none yet: a band under the totals.
     *
     * @return array{x: float, y: float, w: float, h: float}
     */
    public static function customDefault(): array
    {
        return ['x' => 12, 'y' => 240, 'w' => 90, 'h' => 30];
    }

    /**
     * The full default layout with every built-in block visible.
     *
     * @return array{blocks: list<array<string, mixed>>}
     */
    public static function default(): array
    {
        return ['blocks' => self::normalize(['blocks' => []])['blocks']];
    }

    /**
     * Clamp a submitted A4 layout to the page and fill any missing built-in block from the defaults.
     * Custom blocks are kept in submitted order, up to MAX_CUSTOM_BLOCKS.
     *
     * @param  array<string, mixed>  $layout
     * @return array{blocks: list<array<string, mixed>>}
     */
    public static function normalize(array $layout): array
    {
        $submitted = self::indexSubmitted($layout);

        $blocks = [];
        foreach (self::defaults() as $key => $fallback) {
            $blocks[] = self::placedBlock($key, $submitted[$key] ?? [], $fallback);
        }

        foreach (self::submittedCustomKeys($submitted) as $key) {
            $input = $submitted[$key];
            $blocks[] = self::placedBlock($key, $input, self::customDefault()) + [
                'title' => self::text($input['title'] ?? '', self::TITLE_MAX),
                'body' => self::text($input['body'] ?? '', self::BODY_MAX),
            ];
        }

        return ['blocks' => $blocks];
    }

    /**
     * Block keys for a paper size. A4 keys come from keys(); thermal rolls use the stacking order.
     *
     * @return list<string>
     */
    public static function keysFor(InvoicePaperSize $paper): array
    {
        return $paper->isThermal() ? self::thermalOrder() : self::keys();
    }

    /**
     * Default layout for a paper size, every built-in block visible.
     *
     * @return array{blocks: list<array<string, mixed>>}
     */
    public static function defaultFor(InvoicePaperSize $paper): array
    {
        return self::forPaper($paper, ['blocks' => []]);
    }

    /**
     * Clean a submitted layout for the template's paper size.
     *
     * @param  array<string, mixed>  $layout
     * @return array{blocks: list<array<string, mixed>>}
     */
    public static function forPaper(InvoicePaperSize $paper, array $layout): array
    {
        return $paper->isThermal() ? self::normalizeThermal($layout) : self::normalize($layout);
    }

    /**
     * Thermal receipts stack their blocks top to bottom. The stored order is the print order.
     *
     * @return list<string>
     */
    public static function thermalOrder(): array
    {
        return ['logo', 'brand', 'title', 'meta', 'seller', 'buyer', 'items', 'totals', 'payment', 'qr', 'footer'];
    }

    /**
     * Keep the submitted order (missing built-in blocks are appended in default order) and clamp text size.
     * Thermal blocks carry key, visible and font; custom blocks also carry title and body.
     * Custom blocks appear only where the submitted layout placed them.
     *
     * @param  array<string, mixed>  $layout
     * @return array{blocks: list<array<string, mixed>>}
     */
    public static function normalizeThermal(array $layout): array
    {
        $allowed = array_flip([...self::thermalOrder(), ...self::customKeys()]);
        $seen = [];
        $customCount = 0;
        $blocks = [];

        foreach ((array) ($layout['blocks'] ?? []) as $block) {
            if (! is_array($block) || ! isset($block['key'])) {
                continue;
            }
            $key = (string) $block['key'];
            if (! isset($allowed[$key]) || isset($seen[$key])) {
                continue;
            }
            if (self::isCustom($key)) {
                if ($customCount >= self::MAX_CUSTOM_BLOCKS) {
                    continue;
                }
                $customCount++;
            }
            $seen[$key] = true;
            $blocks[] = self::thermalBlock($key, $block);
        }

        foreach (self::thermalOrder() as $key) {
            if (! isset($seen[$key])) {
                $blocks[] = self::thermalBlock($key, []);
            }
        }

        return ['blocks' => $blocks];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array{x: float, y: float, w: float, h: float}  $fallback
     * @return array<string, mixed>
     */
    private static function placedBlock(string $key, array $input, array $fallback): array
    {
        $w = self::clamp($input['w'] ?? $fallback['w'], self::MIN_SIZE, self::PAGE_WIDTH);
        $h = self::clamp($input['h'] ?? $fallback['h'], self::MIN_SIZE, self::PAGE_HEIGHT);

        return [
            'key' => $key,
            'visible' => array_key_exists('visible', $input) ? (bool) $input['visible'] : true,
            'x' => round(self::clamp($input['x'] ?? $fallback['x'], 0, self::PAGE_WIDTH - $w), 1),
            'y' => round(self::clamp($input['y'] ?? $fallback['y'], 0, self::PAGE_HEIGHT - $h), 1),
            'w' => round($w, 1),
            'h' => round($h, 1),
            'font' => round(self::clamp($input['font'] ?? 1, self::MIN_FONT, self::MAX_FONT), 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function thermalBlock(string $key, array $input): array
    {
        $block = [
            'key' => $key,
            'visible' => array_key_exists('visible', $input) ? (bool) $input['visible'] : true,
            'font' => round(self::clamp($input['font'] ?? 1, self::MIN_FONT, self::MAX_FONT), 2),
        ];

        if (self::isCustom($key)) {
            $block['title'] = self::text($input['title'] ?? '', self::TITLE_MAX);
            $block['body'] = self::text($input['body'] ?? '', self::BODY_MAX);
        }

        return $block;
    }

    /**
     * @param  array<string, mixed>  $layout
     * @return array<string, array<string, mixed>>
     */
    private static function indexSubmitted(array $layout): array
    {
        $submitted = [];
        foreach ((array) ($layout['blocks'] ?? []) as $block) {
            if (is_array($block) && isset($block['key'])) {
                $submitted[(string) $block['key']] = $block;
            }
        }

        return $submitted;
    }

    /**
     * Custom keys present in the submitted layout, in submitted order, capped at the slot count.
     *
     * @param  array<string, array<string, mixed>>  $submitted
     * @return list<string>
     */
    private static function submittedCustomKeys(array $submitted): array
    {
        $allowed = array_flip(self::customKeys());
        $keys = [];
        foreach (array_keys($submitted) as $key) {
            if (isset($allowed[$key]) && count($keys) < self::MAX_CUSTOM_BLOCKS) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    private static function text(mixed $value, int $max): string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return '';
        }

        return mb_substr(trim((string) $value), 0, $max);
    }

    private static function clamp(mixed $value, float $min, float $max): float
    {
        return min($max, max($min, (float) $value));
    }
}
