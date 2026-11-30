<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Business date (BUSINESS-DATE-001): branch day start time, plus business_date on orders and payments.
 * Existing rows get DATE(created_at) as their business date.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('branches', 'business_day_starts_at')) {
            Schema::table('branches', function (Blueprint $table) {
                $table->time('business_day_starts_at')->default('00:00:00');
            });
        }

        foreach (['orders', 'payments'] as $table) {
            if (! Schema::hasColumn($table, 'business_date')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->date('business_date')->nullable()->index();
                });
            }

            DB::table($table)->whereNull('business_date')->update([
                'business_date' => DB::raw('DATE(created_at)'),
            ]);

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->date('business_date')->nullable(false)->change();
            });
        }
    }

    public function down(): void
    {
        foreach (['orders', 'payments'] as $table) {
            if (Schema::hasColumn($table, 'business_date')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->dropIndex(['business_date']);
                    $blueprint->dropColumn('business_date');
                });
            }
        }

        if (Schema::hasColumn('branches', 'business_day_starts_at')) {
            Schema::table('branches', function (Blueprint $table) {
                $table->dropColumn('business_day_starts_at');
            });
        }
    }
};
