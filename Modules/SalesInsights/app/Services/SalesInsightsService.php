<?php

namespace Modules\SalesInsights\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Read-only reporting queries. Every query runs on the sales_readonly connection, so this service
 * cannot write even if a query is wrong. Money columns stay as DECIMAL strings for exact display.
 */
class SalesInsightsService
{
    public const MAX_DAYS = 366;

    public const MAX_PRODUCT_ROWS = 100;

    private const TIMEZONE = 'Asia/Kolkata';

    private const PRODUCT_SORTS = [
        'quantity' => 'units_sold',
        'revenue' => 'revenue',
    ];

    /**
     * Resolve the requested business-date range. Defaults to today (India time) and rejects
     * reversed or oversized ranges.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function resolveRange(?string $from, ?string $to): array
    {
        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
        $end = $to ? CarbonImmutable::parse($to, self::TIMEZONE)->startOfDay() : $today;
        $start = $from ? CarbonImmutable::parse($from, self::TIMEZONE)->startOfDay() : $end;

        if ($start->greaterThan($end)) {
            throw new RuntimeException('The start date must be on or before the end date.');
        }

        if ($start->diffInDays($end) >= self::MAX_DAYS) {
            throw new RuntimeException('The date range is limited to '.self::MAX_DAYS.' days.');
        }

        return [$start, $end];
    }

    /**
     * The branch used when the request does not name one: the first active branch.
     */
    public function defaultBranchId(): ?int
    {
        $id = $this->db()->table('branches')->whereNull('deleted_at')->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Totals, day-by-day sales and payment split for the range.
     */
    public function overview(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $bounds = [$branchId, $from->toDateString(), $to->toDateString()];

        $summary = $this->db()->selectOne(
            "SELECT COUNT(*) AS bills,
                    COALESCE(SUM(total), 0) AS gross_sales,
                    COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total ELSE 0 END), 0) AS paid_sales,
                    COALESCE(SUM(CASE WHEN payment_status <> 'paid' THEN total ELSE 0 END), 0) AS unpaid_sales,
                    COALESCE(SUM(guest_count), 0) AS guests,
                    COALESCE(AVG(total), 0) AS average_bill,
                    SUM(CASE WHEN type = 'dine_in' THEN 1 ELSE 0 END) AS dine_in_bills,
                    SUM(CASE WHEN type = 'takeaway' THEN 1 ELSE 0 END) AS takeaway_bills
             FROM orders
             WHERE branch_id = ? AND business_date BETWEEN ? AND ? AND status <> 'cancelled'",
            $bounds,
        );

        $daily = $this->db()->select(
            "SELECT business_date AS day, COUNT(*) AS bills, COALESCE(SUM(total), 0) AS gross_sales
             FROM orders
             WHERE branch_id = ? AND business_date BETWEEN ? AND ? AND status <> 'cancelled'
             GROUP BY business_date
             ORDER BY business_date
             LIMIT ?",
            [...$bounds, self::MAX_DAYS],
        );

        $payments = $this->db()->select(
            "SELECT method, COUNT(*) AS payments, COALESCE(SUM(amount), 0) AS amount
             FROM payments
             WHERE branch_id = ? AND business_date BETWEEN ? AND ?
               AND type = 'payment' AND voided_at IS NULL
             GROUP BY method
             ORDER BY amount DESC",
            $bounds,
        );

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'summary' => (array) $summary,
            'daily' => $this->rows($daily),
            'payments' => $this->rows($payments),
        ];
    }

    /**
     * Products ranked by units sold or revenue, optionally filtered by a name fragment.
     */
    public function products(
        int $branchId,
        CarbonImmutable $from,
        CarbonImmutable $to,
        string $sort = 'quantity',
        int $limit = 10,
        ?string $search = null,
    ): array {
        $orderBy = self::PRODUCT_SORTS[$sort] ?? self::PRODUCT_SORTS['quantity'];
        $limit = max(1, min($limit, self::MAX_PRODUCT_ROWS));

        $bindings = [$branchId, $from->toDateString(), $to->toDateString()];
        $nameFilter = '';

        if ($search !== null && trim($search) !== '') {
            $nameFilter = "AND JSON_UNQUOTE(JSON_EXTRACT(p.name, '$.en')) LIKE ?";
            $bindings[] = '%'.addcslashes(trim($search), '%_\\').'%';
        }

        $bindings[] = $limit;

        $rows = $this->db()->select(
            "SELECT op.product_id,
                    JSON_UNQUOTE(JSON_EXTRACT(p.name, '$.en')) AS product,
                    SUM(op.quantity) AS units_sold,
                    COALESCE(SUM(op.total), 0) AS revenue,
                    COUNT(DISTINCT o.id) AS bills
             FROM order_products op
             JOIN orders o ON o.id = op.order_id
             LEFT JOIN products p ON p.id = op.product_id
             WHERE o.branch_id = ? AND o.business_date BETWEEN ? AND ?
               AND o.status <> 'cancelled' AND op.status <> 'cancelled'
               {$nameFilter}
             GROUP BY op.product_id, product
             ORDER BY {$orderBy} DESC
             LIMIT ?",
            $bindings,
        );

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'sort' => array_key_exists($sort, self::PRODUCT_SORTS) ? $sort : 'quantity',
            'items' => $this->rows($rows),
        ];
    }

    /**
     * Ingredients that are out of stock or at or below their alert level.
     */
    public function stock(int $branchId): array
    {
        $outOfStock = $this->db()->select(
            "SELECT JSON_UNQUOTE(JSON_EXTRACT(name, '$.en')) AS ingredient, current_stock
             FROM ingredients
             WHERE branch_id = ? AND deleted_at IS NULL AND current_stock <= 0
             ORDER BY ingredient
             LIMIT ?",
            [$branchId, self::MAX_PRODUCT_ROWS],
        );

        $lowStock = $this->db()->select(
            "SELECT JSON_UNQUOTE(JSON_EXTRACT(name, '$.en')) AS ingredient, current_stock, alert_quantity
             FROM ingredients
             WHERE branch_id = ? AND deleted_at IS NULL
               AND alert_quantity > 0 AND current_stock > 0 AND current_stock <= alert_quantity
             ORDER BY ingredient
             LIMIT ?",
            [$branchId, self::MAX_PRODUCT_ROWS],
        );

        return [
            'out_of_stock' => $this->rows($outOfStock),
            'low_stock' => $this->rows($lowStock),
        ];
    }

    private function db(): \Illuminate\Database\Connection
    {
        if (blank(config('salesinsights.readonly.username'))) {
            throw new RuntimeException('The sales read-only database account is not configured (SALES_RO_DB_USERNAME).');
        }

        return DB::connection('sales_readonly');
    }

    /**
     * @param  array<int, object>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function rows(array $rows): array
    {
        return array_map(fn (object $row) => (array) $row, $rows);
    }
}
