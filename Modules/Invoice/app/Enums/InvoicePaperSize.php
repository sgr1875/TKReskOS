<?php

namespace Modules\Invoice\Enums;

/**
 * Paper a invoice template is designed for. A4 uses absolute millimetre placement on a fixed page.
 * Thermal rolls (58mm, 80mm) use a stacked receipt layout: the width is fixed and the length grows with the content.
 */
enum InvoicePaperSize: string
{
    case A4 = 'A4';
    case Paper58mm = '58mm';
    case Paper80mm = '80mm';

    public function isThermal(): bool
    {
        return $this !== self::A4;
    }

    public function widthMm(): int
    {
        return match ($this) {
            self::A4 => 210,
            self::Paper58mm => 58,
            self::Paper80mm => 80,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
