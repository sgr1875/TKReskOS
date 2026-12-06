<?php

namespace Modules\Dashboard\Services\DailyOps;

use Illuminate\Support\Facades\DB;

/**
 * Read-only day operations summary for a branch and date range: sales by channel, product-wise sales,
 * production list, cost of goods, stock position and day-closing status.
 */
class DailyOpsSummary
{
    private const SALES_STATUSES = ['served', 'completed'];

    private const OPEN_STATUSES = ['pending', 'confirmed', 'preparing', 'ready'];

    private const CANCELLED_STATUSES = ['cancelled', 'refunded'];

    private const CHANNELS = ['dine_in', 'takeaway', 'whatsapp', 'swiggy', 'zomato'];

    /**
     * @return array<string, mixed>
     */
    public function summary(int $branchId, string $from, string $to): array
    {
        return [
            'branch_id' => $branchId,
            'from' => $from,
            'to' => $to,
            'sales' => $this->sales($branchId, $from, $to),
            'channels' => $this->channels($branchId, $from, $to),
            'products' => $this->products($branchId, $from, $to),
            'cogs' => $this->cogs($branchId, $from, $to),
            'production_cost' => $this->productionCost($branchId, $from, $to),
            'stock' => $this->stock($branchId),
            'day_closing' => $from === $to
                ? $this->dayClosing($branchId, $from)
                : ['closed' => null, 'reference_no' => null, 'closed_at' => null],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sales(int $branchId, string $from, string $to): array
    {
        $base = DB::table('orders')
            ->where('branch_id', $branchId)
            ->whereBetween('business_date', [$from, $to]);

        $sold = (clone $base)->whereIn('status', self::SALES_STATUSES);

        return [
            'orders' => (int) (clone $sold)->count(),
            'total' => round((float) (clone $sold)->sum('total'), 2),
            'open_orders' => (int) (clone $base)->whereIn('status', self::OPEN_STATUSES)->count(),
            'cancelled_orders' => (int) (clone $base)->whereIn('status', self::CANCELLED_STATUSES)->count(),
        ];
    }

    /**
     * Sales split by channel. Aggregator and WhatsApp orders use their source; other orders use their type.
     *
     * @return array<int, array<string, mixed>>
     */
    private function channels(int $branchId, string $from, string $to): array
    {
        $rows = DB::table('orders')
            ->where('branch_id', $branchId)
            ->whereBetween('business_date', [$from, $to])
            ->whereIn('status', self::SALES_STATUSES)
            ->selectRaw("CASE
                WHEN source IN ('swiggy','zomato','whatsapp') THEN source
                WHEN type = 'dine_in' THEN 'dine_in'
                ELSE 'takeaway' END AS channel,
                COUNT(*) AS orders, SUM(total) AS total")
            ->groupBy('channel')
            ->get()
            ->keyBy('channel');

        return collect(self::CHANNELS)->map(function (string $channel) use ($rows) {
            $r = $rows->get($channel);

            return [
                'channel' => $channel,
                'orders' => (int) ($r->orders ?? 0),
                'total' => round((float) ($r->total ?? 0), 2),
            ];
        })->values()->all();
    }

    /**
     * Product-wise sales and production quantities, with a per-day breakdown for the production list.
     *
     * @return array<int, array<string, mixed>>
     */
    private function products(int $branchId, string $from, string $to): array
    {
        $rows = DB::table('order_products as op')
            ->join('orders as o', 'o.id', '=', 'op.order_id')
            ->join('products as p', 'p.id', '=', 'op.product_id')
            ->where('o.branch_id', $branchId)
            ->whereBetween('o.business_date', [$from, $to])
            ->whereIn('o.status', self::SALES_STATUSES)
            ->whereNotIn('op.status', self::CANCELLED_STATUSES)
            ->groupBy('p.id', 'p.name', 'o.business_date')
            ->get([
                'p.id', 'p.name',
                'o.business_date',
                DB::raw('SUM(op.quantity) as qty'),
                DB::raw('SUM(op.total) as amount'),
                DB::raw('SUM(op.cost_price) as cost'),
            ]);

        $products = [];
        foreach ($rows as $r) {
            $name = json_decode((string) $r->name, true);
            $label = is_array($name) ? (string) ($name['en'] ?? reset($name)) : (string) $r->name;
            $id = (int) $r->id;

            $products[$id] ??= ['product_id' => $id, 'name' => $label, 'quantity' => 0, 'amount' => 0.0, 'cost' => 0.0, 'by_day' => []];
            $products[$id]['quantity'] += (int) $r->qty;
            $products[$id]['amount'] += (float) $r->amount;
            $products[$id]['cost'] += (float) $r->cost;
            $products[$id]['by_day'][(string) $r->business_date] = (int) $r->qty;
        }

        return collect($products)
            ->map(fn (array $p) => [...$p, 'amount' => round($p['amount'], 2), 'cost' => round($p['cost'], 2)])
            ->sortByDesc('quantity')
            ->values()
            ->all();
    }

    /**
     * Cost of goods from the cost recorded on each sold order line.
     *
     * @return array<string, mixed>
     */
    private function cogs(int $branchId, string $from, string $to): array
    {
        $row = DB::table('order_products as op')
            ->join('orders as o', 'o.id', '=', 'op.order_id')
            ->where('o.branch_id', $branchId)
            ->whereBetween('o.business_date', [$from, $to])
            ->whereIn('o.status', self::SALES_STATUSES)
            ->whereNotIn('op.status', self::CANCELLED_STATUSES)
            ->selectRaw('COUNT(*) as line_count, SUM(op.cost_price) as cost, SUM(op.cost_price > 0) as costed_count')
            ->first();

        $sales = $this->sales($branchId, $from, $to)['total'];
        $cost = round((float) ($row->cost ?? 0), 2);
        $costed = (int) ($row->costed_count ?? 0);

        return [
            'cost' => $cost,
            'lines' => (int) ($row->line_count ?? 0),
            'costed_lines' => $costed,
            'gross_profit' => $costed > 0 ? round($sales - $cost, 2) : null,
        ];
    }

    /**
     * Ingredient consumption for the range's orders, priced at the current ingredient cost.
     *
     * @return array<string, mixed>
     */
    private function productionCost(int $branchId, string $from, string $to): array
    {
        $row = DB::table('order_product_ingredient_snapshots as s')
            ->join('orders as o', 'o.id', '=', 's.order_id')
            ->join('ingredients as i', 'i.id', '=', 's.ingredient_id')
            ->where('o.branch_id', $branchId)
            ->whereBetween('o.business_date', [$from, $to])
            ->selectRaw('COUNT(*) as rows_count, SUM(s.quantity * i.cost_per_unit) as cost')
            ->first();

        return [
            'cost' => round((float) ($row->cost ?? 0), 2),
            'snapshot_rows' => (int) ($row->rows_count ?? 0),
        ];
    }

    /**
     * Current stock position (not range-based).
     *
     * @return array<string, mixed>
     */
    private function stock(int $branchId): array
    {
        $rows = DB::table('ingredients as i')
            ->leftJoin('units as u', 'u.id', '=', 'i.unit_id')
            ->where('i.branch_id', $branchId)
            ->whereNull('i.deleted_at')
            ->get(['i.id', 'i.name', 'i.current_stock', 'i.alert_quantity', 'i.cost_per_unit', 'u.name as unit_name']);

        $items = $rows->map(function ($r) {
            $name = json_decode((string) $r->name, true);
            $unit = json_decode((string) $r->unit_name, true);
            $stock = (float) $r->current_stock;
            $cost = (float) $r->cost_per_unit;
            $alert = (float) $r->alert_quantity;

            return [
                'id' => (int) $r->id,
                'name' => is_array($name) ? (string) ($name['en'] ?? reset($name)) : (string) $r->name,
                'unit' => is_array($unit) ? (string) ($unit['en'] ?? reset($unit)) : (string) $r->unit_name,
                'quantity' => round($stock, 4),
                'alert_quantity' => round($alert, 4),
                'cost_per_unit' => round($cost, 4),
                'value' => round($stock * $cost, 2),
                'status' => $stock <= 0 ? 'out' : ($alert > 0 && $stock <= $alert ? 'low' : 'ok'),
            ];
        })->sortByDesc('value')->values();

        return [
            'total_value' => round((float) $items->sum('value'), 2),
            'out_of_stock' => $items->where('status', 'out')->values()->all(),
            'low_stock' => $items->where('status', 'low')->values()->all(),
            'items' => $items->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function dayClosing(int $branchId, string $date): array
    {
        $closing = DB::table('daily_finance_day_closings')
            ->where('branch_id', $branchId)
            ->whereDate('date', $date)
            ->first(['reference_no', 'created_at']);

        return [
            'closed' => (bool) $closing,
            'reference_no' => $closing->reference_no ?? null,
            'closed_at' => $closing->created_at ?? null,
        ];
    }
}
