<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Company-level tenancy.
 *
 * Adds a companies table, then company_id on branches, users and every table
 * that already carries branch_id. Existing rows are backfilled to the default
 * company (id 1). Branch scoping is unchanged; company scoping sits above it.
 */
return new class extends Migration
{
    private const DEFAULT_COMPANY_ID = 1;

    /**
     * Tables that get company_id, in addition to branches (which holds it directly).
     *
     * @var list<string>
     */
    private array $scopedTables = [
        'approval_requests',
        'daily_finance_cash_handovers',
        'daily_finance_day_closings',
        'daily_finance_payment_settlements',
        'daily_finance_payment_settlement_receipts',
        'discounts',
        'floors',
        'gift_cards',
        'gift_card_batches',
        'gift_card_breakage_batches',
        'gift_card_transactions',
        'immutable_audit_events',
        'ingredientables',
        'ingredients',
        'inventory_cost_balances',
        'inventory_counts',
        'inventory_count_items',
        'inventory_stock_sync_jobs',
        'invoices',
        'menus',
        'online_menus',
        'options',
        'option_values',
        'orders',
        'order_product_ingredient_snapshots',
        'payments',
        'pos_cash_movements',
        'pos_registers',
        'pos_sessions',
        'printers',
        'print_agents',
        'purchases',
        'reservations',
        'reservation_deposit_transactions',
        'reservation_settings',
        'reservation_table_blocks',
        'reservation_waitlists',
        'stock_movements',
        'suppliers',
        'tables',
        'table_merges',
        'taxes',
        'users',
        'vouchers',
        'zones',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('companies')) {
            Schema::create('companies', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! DB::table('companies')->where('id', self::DEFAULT_COMPANY_ID)->exists()) {
            DB::table('companies')->insert([
                'id' => self::DEFAULT_COMPANY_ID,
                'name' => 'Default Company',
                'slug' => 'default',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (array_merge(['branches'], $this->scopedTables) as $table) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'company_id')) {
                continue;
            }

            // 1. nullable column, so existing rows are not rejected
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('company_id')->nullable()->index();
            });

            // 2. backfill every existing row into the default company
            DB::table($table)->whereNull('company_id')->update(['company_id' => self::DEFAULT_COMPANY_ID]);

            // 3. required from now on
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('company_id')->nullable(false)->change();
            });

            // 4. enforce the link to companies
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreign('company_id')->references('id')->on('companies')->restrictOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_merge(['branches'], $this->scopedTables) as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'company_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropForeign(['company_id']);
                $blueprint->dropColumn('company_id');
            });
        }

        Schema::dropIfExists('companies');
    }
};
