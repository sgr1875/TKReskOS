<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the indent issue and return movement types to stock_movements.type.
 * MySQL stores the type as an ENUM, so the list is widened here. Other drivers store it as text.
 */
return new class extends Migration
{
    private const TYPES = [
        'in', 'out', 'spoil', 'adjust_add', 'adjust_subtract', 'transfer_in', 'transfer_out',
        'return_supplier', 'sample', 'waste', 'staff_meal', 'indent_issue', 'indent_return',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement($this->alter(self::TYPES));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement($this->alter(array_values(array_diff(self::TYPES, ['indent_issue', 'indent_return']))));
    }

    /**
     * @param  list<string>  $types
     */
    private function alter(array $types): string
    {
        $list = implode(',', array_map(fn (string $type) => "'".$type."'", $types));

        return "ALTER TABLE stock_movements MODIFY `type` ENUM({$list}) NOT NULL";
    }
};
