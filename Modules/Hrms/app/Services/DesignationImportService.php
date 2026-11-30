<?php

namespace Modules\Hrms\Services;

use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Hrms\Support\TabularFile;

/**
 * Imports HR designations from CSV. Columns: name (required), description, salary_grade, is_active (yes/no).
 * An existing name is updated, a new name is created. Nothing is written until save().
 */
class DesignationImportService
{
    public const TEMPLATE_HEADERS = ['name', 'description', 'salary_grade', 'is_active'];

    public function template(): string
    {
        return TabularFile::csv(self::TEMPLATE_HEADERS, [
            ['Chef', 'Kitchen head', 'G3', 'yes'],
            ['Waiter', '', '', 'yes'],
        ]);
    }

    /**
     * @return array{rows: list<array<string, mixed>>, creates: int, updates: int, invalid: int}
     */
    public function preview(UploadedFile $file): array
    {
        $existing = DB::table('hr_designations')
            ->where('company_id', 1)
            ->get(['id', 'name'])
            ->mapWithKeys(fn ($row) => [mb_strtolower(trim($row->name)) => $row->id])
            ->all();

        $seen = [];
        $planned = [];
        foreach (TabularFile::read($file, ['name']) as $entry) {
            $v = $entry['values'];
            $row = [
                'line' => $entry['line'],
                'name' => $v['name'] ?? '',
                'description' => ($v['description'] ?? '') === '' ? null : $v['description'],
                'salary_grade' => ($v['salary_grade'] ?? '') === '' ? null : mb_substr($v['salary_grade'], 0, 40),
                'is_active' => TabularFile::bool($v['is_active'] ?? ''),
            ];
            $key = mb_strtolower($row['name']);
            $item = $row + ['action' => null, 'message' => null, 'target_id' => $existing[$key] ?? null];

            if ($row['name'] === '') {
                $item['action'] = 'invalid';
                $item['message'] = 'Name is required.';
            } elseif (mb_strlen($row['name']) > 120) {
                $item['action'] = 'invalid';
                $item['message'] = 'Name is longer than 120 characters.';
            } elseif (isset($seen[$key])) {
                $item['action'] = 'invalid';
                $item['message'] = 'Repeated in this file (line '.$seen[$key].').';
            } elseif ($row['is_active'] === null) {
                $item['action'] = 'invalid';
                $item['message'] = 'is_active must be yes or no.';
            } else {
                $item['action'] = $item['target_id'] ? 'update' : 'create';
                $seen[$key] = $row['line'];
            }
            $planned[] = $item;
        }

        return $this->summary($planned);
    }

    /**
     * Write every row in one transaction. Any invalid row stops the save, so the file is never half applied.
     *
     * @return array{created: int, updated: int}
     */
    public function save(UploadedFile $file): array
    {
        $preview = $this->preview($file);
        if ($preview['invalid'] > 0) {
            throw new DomainException('The file has invalid rows. Fix them and preview again.');
        }
        if ($preview['rows'] === []) {
            throw new DomainException('The file has no designations to import.');
        }

        $now = now();

        return DB::transaction(function () use ($preview, $now) {
            $created = 0;
            $updated = 0;
            foreach ($preview['rows'] as $row) {
                $data = [
                    'name' => $row['name'],
                    'description' => $row['description'],
                    'salary_grade' => $row['salary_grade'],
                    'is_active' => $row['is_active'],
                    'updated_at' => $now,
                ];
                if ($row['action'] === 'update') {
                    DB::table('hr_designations')->where('id', $row['target_id'])->update($data);
                    $updated++;
                } else {
                    DB::table('hr_designations')->insert($data + ['company_id' => 1, 'created_at' => $now]);
                    $created++;
                }
            }

            return ['created' => $created, 'updated' => $updated];
        });
    }

    /**
     * @param  list<array<string, mixed>>  $planned
     * @return array{rows: list<array<string, mixed>>, creates: int, updates: int, invalid: int}
     */
    private function summary(array $planned): array
    {
        return [
            'rows' => $planned,
            'creates' => count(array_filter($planned, fn ($r) => $r['action'] === 'create')),
            'updates' => count(array_filter($planned, fn ($r) => $r['action'] === 'update')),
            'invalid' => count(array_filter($planned, fn ($r) => $r['action'] === 'invalid')),
        ];
    }
}
