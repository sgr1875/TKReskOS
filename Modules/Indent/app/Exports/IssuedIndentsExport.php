<?php

namespace Modules\Indent\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Every item of the indents issued on one date, with a day total and a summary.
 *
 * The spreadsheet writer drops numeric zeros, so zeros are written as the text "0".
 */
class IssuedIndentsExport implements FromArray, WithHeadings, WithTitle
{
    /** @param  array<int, array<string, mixed>>  $rows */
    public function __construct(private array $rows, private string $date) {}

    public function headings(): array
    {
        return ['Indent', 'Department', 'Requested by', 'Status', 'Item', 'Unit', 'Requested qty', 'Approved qty', 'Issued qty', 'Rate', 'Requested value', 'Approved value', 'Issued value'];
    }

    public function array(): array
    {
        $out = [];
        foreach ($this->rows as $r) {
            $out[] = [
                $r['number'], $r['department'], $r['requested_by'], $r['status'], $r['item'], $r['unit'],
                $this->num($r['requested_qty']), $this->num($r['approved_qty']), $this->num($r['issued_qty']),
                $this->num($r['rate']), $this->num($r['requested_value']), $this->num($r['approved_value']), $this->num($r['issued_value']),
            ];
        }

        $sum = fn (string $key) => round(array_sum(array_column($this->rows, $key)), 2);
        $out[] = [];
        $out[] = [
            'Day total', '', '', '', '', '',
            $this->num($sum('requested_qty')), $this->num($sum('approved_qty')), $this->num($sum('issued_qty')),
            '', $this->num($sum('requested_value')), $this->num($sum('approved_value')), $this->num($sum('issued_value')),
        ];
        $out[] = ['Indents', $this->count('number')];
        $out[] = ['Items', count($this->rows)];

        return $out;
    }

    public function title(): string
    {
        return 'Issued '.$this->date;
    }

    private function count(string $key): string
    {
        return (string) count(array_unique(array_column($this->rows, $key)));
    }

    /** @return string|float  zeros and blanks as text "0"/"" so they are not dropped */
    private function num(mixed $value): string|float
    {
        if ($value === null || $value === '') {
            return '';
        }
        $v = round((float) $value, 2);

        return $v == 0.0 ? '0' : $v;
    }
}
