<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'bank_ifsc' => 11,
        'bank_city' => 80,
        'bank_state' => 80,
        'bank_address' => 500,
    ];

    public function up(): void
    {
        Schema::table('hr_employees', function (Blueprint $t) {
            foreach (self::COLUMNS as $column => $length) {
                if (! Schema::hasColumn('hr_employees', $column)) {
                    $t->string($column, $length)->nullable();
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('hr_employees', function (Blueprint $t) {
            foreach (array_keys(self::COLUMNS) as $column) {
                if (Schema::hasColumn('hr_employees', $column)) {
                    $t->dropColumn($column);
                }
            }
        });
    }
};
