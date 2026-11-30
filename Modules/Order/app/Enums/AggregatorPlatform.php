<?php

namespace Modules\Order\Enums;

/**
 * Delivery platforms that can send orders into TKRestOS. The value is also the order's `source`.
 */
enum AggregatorPlatform: string
{
    case Swiggy = 'swiggy';
    case Zomato = 'zomato';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Swiggy => 'Swiggy',
            self::Zomato => 'Zomato',
        };
    }
}
