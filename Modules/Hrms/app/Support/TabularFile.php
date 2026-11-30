<?php

namespace Modules\Hrms\Support;

use DomainException;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Reads a CSV (or Excel) sheet for HRMS imports. The first row is the header; header names are
 * normalised (case, spaces and hyphens become underscores), so "Salary Grade" matches salary_grade.
 * Blank rows are skipped and each row keeps its sheet line number for error messages.
 */
final class TabularFile
{
    public const MAX_ROWS = 500;

    /**
     * @param  list<string>  $required  header names that must be present
     * @return list<array{line: int, values: array<string, string>}>
     */
    public static function read(UploadedFile $file, array $required): array
    {
        $previous = error_reporting();
        error_reporting($previous & ~E_DEPRECATED);
        try {
            $data = IOFactory::load($file->getRealPath())->getActiveSheet()->toArray(null, true, true, false);
        } finally {
            error_reporting($previous);
        }
        if ($data === []) {
            throw new DomainException('The file is empty.');
        }

        $header = array_map(
            fn ($h) => str_replace([' ', '-'], '_', mb_strtolower(trim((string) $h))),
            array_shift($data),
        );
        foreach ($required as $column) {
            if (! in_array($column, $header, true)) {
                throw new DomainException("The first row must contain a \"$column\" column.");
            }
        }

        $rows = [];
        $line = 1;
        foreach ($data as $cells) {
            $line++;
            if (count(array_filter($cells, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw new DomainException('A file can hold at most '.self::MAX_ROWS.' rows.');
            }
            $values = [];
            foreach ($header as $i => $column) {
                if ($column !== '') {
                    $values[$column] = trim((string) ($cells[$i] ?? ''));
                }
            }
            $rows[] = ['line' => $line, 'values' => $values];
        }

        return $rows;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $samples
     */
    public static function csv(array $headers, array $samples): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $headers);
        foreach ($samples as $sample) {
            fputcsv($handle, $sample);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /** Parse a Y-m-d date, or return null. */
    public static function date(string $value): ?string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }

    public static function bool(string $value): ?bool
    {
        return match (mb_strtolower($value)) {
            '', 'yes', 'y', 'true', '1' => true,
            'no', 'n', 'false', '0' => false,
            default => null,
        };
    }
}
