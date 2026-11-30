<?php

namespace Modules\Hrms\Services;

use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Hrms\Support\TabularFile;

/**
 * Imports employees from CSV. Required: employee_code, name, joined_on (YYYY-MM-DD), emergency_contact.
 * Optional: phone, email, gender (male/female/other), date_of_birth, status, designation (existing designation name),
 * branch (existing branch name). An existing employee_code is updated, a new code is created.
 * Designation and branch are matched by name; a name that does not exist is an error, not created.
 * Nothing is written until save(). Sensitive fields (ID, bank) are not imported.
 */
class EmployeeImportService
{
    public const TEMPLATE_HEADERS = [
        'employee_code', 'name', 'joined_on', 'emergency_contact', 'phone', 'email',
        'gender', 'date_of_birth', 'status', 'designation', 'branch',
    ];

    private const GENDERS = ['male', 'female', 'other'];

    private const STATUSES = ['active', 'on_leave', 'resigned', 'terminated'];

    public function __construct(private HrmsService $hrms) {}

    public function template(): string
    {
        return TabularFile::csv(self::TEMPLATE_HEADERS, [
            ['EMP-001', 'Ravi Kumar', '2026-01-15', '9876543210', '9123456780', 'ravi@example.com', 'male', '1995-06-20', 'active', 'Chef', 'Main Branch'],
        ]);
    }

    /**
     * @return array{rows: list<array<string, mixed>>, creates: int, updates: int, invalid: int}
     */
    public function preview(UploadedFile $file): array
    {
        $designations = DB::table('hr_designations')->where('company_id', 1)->get(['id', 'name'])
            ->mapWithKeys(fn ($r) => [mb_strtolower(trim($r->name)) => (int) $r->id])->all();
        $branches = $this->branchLookup();
        $existing = DB::table('hr_employees')->where('company_id', 1)
            ->get(['id', 'employee_code'])
            ->mapWithKeys(fn ($r) => [mb_strtolower(trim((string) $r->employee_code)) => (int) $r->id])->all();

        $seen = [];
        $planned = [];
        foreach (TabularFile::read($file, ['employee_code', 'name', 'joined_on', 'emergency_contact']) as $entry) {
            $v = $entry['values'];
            $row = [
                'line' => $entry['line'],
                'employee_code' => $v['employee_code'] ?? '',
                'name' => $v['name'] ?? '',
                'joined_on' => $v['joined_on'] ?? '',
                'emergency_contact' => $v['emergency_contact'] ?? '',
                'phone' => $v['phone'] ?? '',
                'email' => $v['email'] ?? '',
                'gender' => mb_strtolower($v['gender'] ?? ''),
                'date_of_birth' => $v['date_of_birth'] ?? '',
                'status' => mb_strtolower($v['status'] ?? '') ?: 'active',
                'designation' => $v['designation'] ?? '',
                'branch' => $v['branch'] ?? '',
            ];
            $item = $row + ['action' => null, 'message' => null, 'target_id' => null, 'designation_id' => null, 'branch_id' => null];
            $key = mb_strtolower($row['employee_code']);

            $error = $this->validateRow($row, $seen, $key);
            if ($error === null && $row['designation'] !== '') {
                $item['designation_id'] = $designations[mb_strtolower($row['designation'])] ?? null;
                $error = $item['designation_id'] ? null : "Designation \"{$row['designation']}\" not found. Import designations first.";
            }
            if ($error === null && $row['branch'] !== '') {
                $item['branch_id'] = $branches[mb_strtolower($row['branch'])] ?? null;
                $error = $item['branch_id'] ? null : "Branch \"{$row['branch']}\" not found.";
            }

            if ($error !== null) {
                $item['action'] = 'invalid';
                $item['message'] = $error;
            } else {
                $item['target_id'] = $existing[$key] ?? null;
                $item['action'] = $item['target_id'] ? 'update' : 'create';
                $seen[$key] = $row['line'];
            }
            $planned[] = $item;
        }

        return $this->summary($planned);
    }

    /**
     * Write every row in one transaction through the same rules as the employee form.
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
            throw new DomainException('The file has no employees to import.');
        }

        return DB::transaction(function () use ($preview) {
            $created = 0;
            $updated = 0;
            foreach ($preview['rows'] as $row) {
                $payload = [
                    'employee_code' => $row['employee_code'],
                    'name' => $row['name'],
                    'joined_on' => $row['joined_on'],
                    'emergency_contact' => $row['emergency_contact'],
                    'phone' => $row['phone'] ?: null,
                    'email' => $row['email'] ?: null,
                    'gender' => $row['gender'] ?: null,
                    'date_of_birth' => $row['date_of_birth'] ?: null,
                    'status' => $row['status'],
                    'designation_id' => $row['designation_id'],
                    'branch_id' => $row['branch_id'],
                ];
                $this->hrms->saveEmployee(1, $payload, $row['target_id']);
                $row['action'] === 'update' ? $updated++ : $created++;
            }

            return ['created' => $created, 'updated' => $updated];
        });
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, int>  $seen
     */
    private function validateRow(array $row, array $seen, string $key): ?string
    {
        if ($row['employee_code'] === '') {
            return 'Employee code is required.';
        }
        if (mb_strlen($row['employee_code']) > 30) {
            return 'Employee code is longer than 30 characters.';
        }
        if (isset($seen[$key])) {
            return "Employee code repeated in this file (line {$seen[$key]}).";
        }
        if ($row['name'] === '' || mb_strlen($row['name']) > 120) {
            return 'Name is required (max 120 characters).';
        }
        if (TabularFile::date($row['joined_on']) === null) {
            return 'Joined date must be YYYY-MM-DD.';
        }
        if ($row['emergency_contact'] === '' || mb_strlen($row['emergency_contact']) > 30) {
            return 'Emergency contact is required (max 30 characters).';
        }
        if ($row['date_of_birth'] !== '' && TabularFile::date($row['date_of_birth']) === null) {
            return 'Date of birth must be YYYY-MM-DD.';
        }
        if ($row['email'] !== '' && filter_var($row['email'], FILTER_VALIDATE_EMAIL) === false) {
            return 'Email is not valid.';
        }
        if ($row['gender'] !== '' && ! in_array($row['gender'], self::GENDERS, true)) {
            return 'Gender must be male, female or other.';
        }
        if (! in_array($row['status'], self::STATUSES, true)) {
            return 'Status must be active, on_leave, resigned or terminated.';
        }

        return null;
    }

    /** Branch names are stored as translations, so match against every stored locale. */
    private function branchLookup(): array
    {
        $map = [];
        foreach (DB::table('branches')->get(['id', 'name']) as $branch) {
            $names = json_decode((string) $branch->name, true);
            foreach (is_array($names) ? $names : [(string) $branch->name] as $name) {
                $map[mb_strtolower(trim((string) $name))] = (int) $branch->id;
            }
        }

        return $map;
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
