<?php

namespace Modules\Indent\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;
use Modules\Inventory\Models\Unit;

/**
 * Converts between units of the same kind only: mass with mass, volume with volume.
 * Count and custom units convert only to themselves, so "kg" can never be issued
 * from stock held in "unit" or "pc".
 */
final class UnitConversion
{
    /** Size of each unit in grams. */
    private const MASS_G = ['g' => '1', 'kg' => '1000', 'mg' => '0.001', 'oz' => '28.349523125', 'lb' => '453.59237'];

    /** Size of each unit in millilitres. */
    private const VOLUME_ML = ['ml' => '1', 'L' => '1000', 'tsp' => '4.92892', 'tbsp' => '14.78676', 'cup' => '236.588', 'pt' => '473.176', 'qt' => '946.353', 'gal' => '3785.411784'];

    /**
     * Multiplier that turns a quantity in $from into a quantity in $to.
     *
     * @throws ValidationException when the two units are not of the same kind
     */
    public static function factor(Unit $from, Unit $to): BigDecimal
    {
        if ($from->getKey() !== null && $from->getKey() === $to->getKey()) {
            return BigDecimal::one();
        }

        $fromKind = self::kind($from);
        $toKind = self::kind($to);

        $table = match (true) {
            $fromKind === 'mass' && $toKind === 'mass' => self::MASS_G,
            $fromKind === 'volume' && $toKind === 'volume' => self::VOLUME_ML,
            default => null,
        };

        $fromSize = $table[self::symbol($from)] ?? null;
        $toSize = $table[self::symbol($to)] ?? null;

        if ($fromSize === null || $toSize === null) {
            throw ValidationException::withMessages([
                'lines' => self::symbol($from).' cannot be converted to '.self::symbol($to).'.',
            ]);
        }

        return BigDecimal::of($fromSize)->dividedBy($toSize, 12, RoundingMode::HALF_UP);
    }

    /**
     * Ids of the units an ingredient can be requested in: its stock unit plus the units that
     * convert into it (kg and g, but never kg and units).
     *
     * @param  iterable<Unit>  $units
     * @return list<int>
     */
    public static function allowedFor(Unit $stockUnit, iterable $units): array
    {
        $ids = [];
        foreach ($units as $unit) {
            try {
                self::factor($unit, $stockUnit);
                $ids[] = (int) $unit->getKey();
            } catch (ValidationException) {
                // Not convertible: left out of the list.
            }
        }

        return $ids;
    }

    /** The unit's kind: mass, volume, count or custom. */
    private static function kind(Unit $unit): string
    {
        return $unit->type instanceof \BackedEnum ? (string) $unit->type->value : (string) $unit->type;
    }

    public static function symbol(Unit $unit): string
    {
        $raw = (string) $unit->getRawOriginal('symbol');
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? (string) ($decoded['en'] ?? '') : $raw;
    }
}
