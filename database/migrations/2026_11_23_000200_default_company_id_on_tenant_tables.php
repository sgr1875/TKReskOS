<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Give company_id a database default of the default company (id 1) on every tenant table.
 *
 * Model writes already set company_id through HasCompany. This default covers raw inserts
 * (DB::table, seeders, test fixtures) that bypass model events. NOT NULL stays in place.
 */
return new class extends Migration
{
    private const DEFAULT_COMPANY_ID = 1;

    /** @return list<string> */
    private function tables(): array
    {
        $tables = ['branches', 'users', 'products', 'categories'];

        foreach (Schema::getTables() as $table) {
            $name = $table['name'] ?? null;
            if ($name && Schema::hasColumn($name, 'company_id') && ! in_array($name, $tables, true)) {
                $tables[] = $name;
            }
        }

        return $tables;
    }

    public function up(): void
    {
        foreach ($this->tables() as $table) {
            if (! Schema::hasColumn($table, 'company_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('company_id')->default(self::DEFAULT_COMPANY_ID)->nullable(false)->change();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables() as $table) {
            if (! Schema::hasColumn($table, 'company_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('company_id')->nullable(false)->change();
            });
        }
    }
};
