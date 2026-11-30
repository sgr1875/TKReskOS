<?php

namespace Modules\Indent\Tests\Unit;

use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;
use Modules\Indent\Support\UnitConversion;
use Modules\Inventory\Models\Unit;

class UnitConversionTest extends \Tests\TestCase
{
    private function unit(int $id, string $type, string $symbol): Unit
    {
        $unit = new Unit();
        $unit->setRawAttributes(['id' => $id, 'type' => $type, 'symbol' => json_encode(['en' => $symbol])], true);

        return $unit;
    }

    public function test_grams_convert_to_kilograms_and_back(): void
    {
        $g = $this->unit(1, 'mass', 'g');
        $kg = $this->unit(2, 'mass', 'kg');

        $this->assertTrue(BigDecimal::of('1')->multipliedBy(UnitConversion::factor($g, $kg))->isEqualTo('0.001'));
        $this->assertTrue(BigDecimal::of('2')->multipliedBy(UnitConversion::factor($kg, $g))->isEqualTo('2000'));
    }

    public function test_same_unit_is_factor_one(): void
    {
        $kg = $this->unit(2, 'mass', 'kg');

        $this->assertTrue(UnitConversion::factor($kg, $kg)->isEqualTo('1'));
    }

    public function test_mass_cannot_be_issued_from_a_count_stock_unit(): void
    {
        $this->expectException(ValidationException::class);

        UnitConversion::factor($this->unit(2, 'mass', 'kg'), $this->unit(23, 'custom', 'unit'));
    }

    public function test_volume_cannot_be_issued_from_mass_stock(): void
    {
        $this->expectException(ValidationException::class);

        UnitConversion::factor($this->unit(6, 'volume', 'ml'), $this->unit(2, 'mass', 'kg'));
    }
}
