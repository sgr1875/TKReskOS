<?php

namespace Modules\Indent\Services\Indent;

use Illuminate\Support\Facades\DB;

/**
 * Daily consolidated indent value. Values use each ingredient's cost per unit:
 * requested = requested qty, approved = approved qty (or requested when not yet approved),
 * issued = issued qty.
 */
class IndentReportService
{
    /** Indents that never went to the store carry no value. */
    private const EXCLUDED_STATUSES = ['draft', 'cancelled', 'withdrawn'];

    /**
     * @param  array<int, int>  $departmentIds  empty means every department
     * @return array{days: array<int, array<string, mixed>>, totals: array<string, mixed>}
     */
    public function daily(int $branchId, ?string $from, ?string $to, array $departmentIds = []): array
    {
        $rows = DB::table('indents as i')
            ->join('indent_items as ii', 'ii.indent_id', '=', 'i.id')
            ->leftJoin('ingredients as g', 'g.id', '=', 'ii.ingredient_id')
            ->where('i.branch_id', $branchId)
            ->whereNull('i.deleted_at')
            ->whereNotIn('i.status', self::EXCLUDED_STATUSES)
            ->when($from, fn ($q) => $q->whereDate('i.indent_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('i.indent_date', '<=', $to))
            ->when($departmentIds, fn ($q) => $q->whereIn('i.department_id', $departmentIds))
            ->groupBy('i.indent_date')
            ->orderBy('i.indent_date')
            ->selectRaw('i.indent_date as day,
                COUNT(DISTINCT i.id) as indents,
                COUNT(ii.id) as items,
                ROUND(SUM(ii.requested_qty * COALESCE(g.cost_per_unit, 0)), 2) as requested_value,
                ROUND(SUM(COALESCE(ii.approved_qty, ii.requested_qty) * COALESCE(g.cost_per_unit, 0)), 2) as approved_value,
                ROUND(SUM(ii.issued_qty * COALESCE(g.cost_per_unit, 0)), 2) as issued_value')
            ->get();

        $days = $rows->map(fn ($r) => [
            'date' => (string) $r->day,
            'indents' => (int) $r->indents,
            'items' => (int) $r->items,
            'requested_value' => (float) $r->requested_value,
            'approved_value' => (float) $r->approved_value,
            'issued_value' => (float) $r->issued_value,
        ])->values()->all();

        return ['days' => $days, 'totals' => $this->totals($days)];
    }

    /** Statuses that mean stock left the store. */
    private const ISSUED_STATUSES = ['partially_issued', 'issued', 'short_issued', 'partially_received', 'received'];

    /**
     * Indents issued on one date (by indent date), with their issued value.
     *
     * @param  array<int, int>  $departmentIds
     * @return array<int, array<string, mixed>>
     */
    public function issuedOn(int $branchId, string $date, array $departmentIds = []): array
    {
        $indents = DB::table('indents as i')
            ->join('indent_departments as d', 'd.id', '=', 'i.department_id')
            ->leftJoin('users as u', 'u.id', '=', 'i.requested_by')
            ->where('i.branch_id', $branchId)
            ->whereNull('i.deleted_at')
            ->whereDate('i.indent_date', $date)
            ->whereIn('i.status', self::ISSUED_STATUSES)
            ->when($departmentIds, fn ($q) => $q->whereIn('i.department_id', $departmentIds))
            ->orderBy('i.id')
            ->select('i.id', 'i.number', 'i.status', 'd.name as department', 'u.name as requested_by')
            ->get();

        if ($indents->isEmpty()) {
            return [];
        }

        $values = DB::table('indent_items as ii')
            ->leftJoin('ingredients as g', 'g.id', '=', 'ii.ingredient_id')
            ->whereIn('ii.indent_id', $indents->pluck('id'))
            ->groupBy('ii.indent_id')
            ->selectRaw('ii.indent_id, COUNT(ii.id) as items, ROUND(SUM(ii.issued_qty * COALESCE(g.cost_per_unit, 0)), 2) as issued_value')
            ->get()
            ->keyBy('indent_id');

        return $indents->map(fn ($i) => [
            'id' => (int) $i->id,
            'number' => (string) $i->number,
            'status' => (string) $i->status,
            'department' => (string) ($i->department ?? ''),
            'requested_by' => (string) ($i->requested_by ?? ''),
            'items' => (int) ($values[$i->id]->items ?? 0),
            'issued_value' => (float) ($values[$i->id]->issued_value ?? 0),
        ])->values()->all();
    }

    /**
     * One row per item of every indent issued on the date (for the Excel export).
     *
     * @param  array<int, int>  $departmentIds
     * @return array<int, array<string, mixed>>
     */
    public function issuedLinesOn(int $branchId, string $date, array $departmentIds = []): array
    {
        return DB::table('indents as i')
            ->join('indent_items as ii', 'ii.indent_id', '=', 'i.id')
            ->join('indent_departments as d', 'd.id', '=', 'i.department_id')
            ->leftJoin('users as u', 'u.id', '=', 'i.requested_by')
            ->leftJoin('ingredients as g', 'g.id', '=', 'ii.ingredient_id')
            ->leftJoin('units as un', 'un.id', '=', 'ii.unit_id')
            ->where('i.branch_id', $branchId)
            ->whereNull('i.deleted_at')
            ->whereDate('i.indent_date', $date)
            ->whereIn('i.status', self::ISSUED_STATUSES)
            ->when($departmentIds, fn ($q) => $q->whereIn('i.department_id', $departmentIds))
            ->orderBy('i.id')
            ->orderBy('ii.id')
            ->select(
                'i.number', 'd.name as department', 'u.name as requested_by', 'i.status',
                'g.name as item', 'un.symbol as unit',
                'ii.requested_qty', 'ii.approved_qty', 'ii.issued_qty',
                'g.cost_per_unit as rate'
            )
            ->get()
            ->map(fn ($r) => [
                'number' => (string) $r->number,
                'department' => (string) ($r->department ?? ''),
                'requested_by' => (string) ($r->requested_by ?? ''),
                'status' => str_replace('_', ' ', (string) $r->status),
                'item' => $this->englishName($r->item),
                'unit' => $this->englishName($r->unit),
                'requested_qty' => (float) $r->requested_qty,
                'approved_qty' => $r->approved_qty === null ? null : (float) $r->approved_qty,
                'issued_qty' => (float) $r->issued_qty,
                'rate' => round((float) ($r->rate ?? 0), 2),
                'requested_value' => round((float) $r->requested_qty * (float) ($r->rate ?? 0), 2),
                'approved_value' => round((float) ($r->approved_qty ?? $r->requested_qty) * (float) ($r->rate ?? 0), 2),
                'issued_value' => round((float) $r->issued_qty * (float) ($r->rate ?? 0), 2),
            ])
            ->all();
    }

    /** Names are stored as translation JSON ({"en": ...}); export the English text. */
    private function englishName(?string $value): string
    {
        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? (string) ($decoded['en'] ?? reset($decoded) ?: '') : (string) $value;
    }

    /** @return array<string, mixed> */
    public function emptyTotals(): array
    {
        return $this->totals([]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $days
     * @return array<string, mixed>
     */
    private function totals(array $days): array
    {
        return [
            'indents' => array_sum(array_column($days, 'indents')),
            'items' => array_sum(array_column($days, 'items')),
            'requested_value' => round(array_sum(array_column($days, 'requested_value')), 2),
            'approved_value' => round(array_sum(array_column($days, 'approved_value')), 2),
            'issued_value' => round(array_sum(array_column($days, 'issued_value')), 2),
        ];
    }
}
