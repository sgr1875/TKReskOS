<?php

namespace Modules\Hrms\Services;

use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * HR and payroll rules. Money and minutes are computed here only.
 *
 * Payroll rules (no statutory deductions: PF, ESI, professional tax and TDS are not active
 * until reviewed; see the spec section 6.07):
 *  - rostered days   = shift assignments in the month
 *  - present days    = attendance days with worked time
 *  - paid leave days = approved paid leave overlapping the month
 *  - payable days    = min(rostered, present + paid leave)
 *  - base pay        = monthly salary x payable / rostered (full salary if nothing is rostered)
 *  - overtime        = overtime minutes x overtime hourly rate / 60
 *  - advance recovery = min(monthly deduction, balance) per open advance, capped at gross
 */
class HrmsService
{
    public function employees(int $companyId): array
    {
        $rows = BranchScope::employeeQuery($companyId)->orderBy('name')->get()->all();
        foreach ($rows as $r) {
            $r->branch = $this->branchName($r->branch_id ?? null);
        }

        return $rows;
    }

    public const EMPLOYEE_FIELDS = [
        'employee_code', 'name', 'phone', 'email', 'joined_on', 'status', 'date_of_birth', 'gender', 'marital_status',
        'emergency_contact', 'termination_date', 'termination_reason', 'present_address', 'permanent_address', 'notes', 'manager_id', 'branch_id',
    ];
    /** Written and read only with the hrms_payroll permission (the controller strips them otherwise). */
    public const SENSITIVE_FIELDS = ['id_number', 'bank_name', 'bank_branch', 'bank_account_name', 'bank_ifsc', 'bank_city', 'bank_state', 'bank_address'];

    /**
     * Create or update an employee. Only keys present in $d are written, so a form that omits the
     * sensitive fields never blanks them. Department and designation are stored as names too, so
     * existing lists and reports keep working.
     */
    public function saveEmployee(int $companyId, array $d, ?int $id = null): int
    {
        if ($id) {
            BranchScope::requireEmployee($companyId, $id);
        }
        if (array_key_exists('branch_id', $d)) {
            if ($d['branch_id'] !== null && ! DB::table('branches')->where('id', $d['branch_id'])->exists()) {
                throw new DomainException('Branch not found.');
            }
            if (! BranchScope::allowsBranch($d['branch_id'] !== null ? (int) $d['branch_id'] : null)) {
                throw new DomainException('Choose one of your branches.');
            }
        } elseif (! $id && BranchScope::restricted()) {
            throw new DomainException('Choose one of your branches.');
        }
        $clean = fn ($v) => is_string($v) && trim($v) === '' ? null : (is_string($v) ? trim($v) : $v);
        $row = [];
        foreach (array_merge(self::EMPLOYEE_FIELDS, self::SENSITIVE_FIELDS) as $f) {
            if (array_key_exists($f, $d)) {
                $row[$f] = $clean($d[$f]);
            }
        }
        if (array_key_exists('department_id', $d)) {
            $row['department_id'] = $d['department_id'] ?: null;
            $row['department'] = $row['department_id']
                ? DB::table('indent_departments')->where('company_id', $companyId)->whereNull('deleted_at')
                    ->where('is_active', true)->where('id', $row['department_id'])->value('name')
                : null;
            if ($row['department_id'] && $row['department'] === null) {
                throw new DomainException('Department not found.');
            }
        }
        if (array_key_exists('designation_id', $d)) {
            $row['designation_id'] = $d['designation_id'] ?: null;
            $row['position'] = $row['designation_id']
                ? DB::table('hr_designations')->where('company_id', $companyId)->where('id', $row['designation_id'])->value('name')
                : null;
            if ($row['designation_id'] && $row['position'] === null) {
                throw new DomainException('Designation not found.');
            }
        }
        if (array_key_exists('employee_code', $d)) {
            $clash = BranchScope::employeeQuery($companyId)
                ->where('employee_code', $d['employee_code'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();
            if ($clash) {
                throw new DomainException('Employee code '.$d['employee_code'].' is already used.');
            }
        }
        if (! empty($row['manager_id']) && (int) $row['manager_id'] === (int) $id) {
            throw new DomainException('An employee cannot manage themselves.');
        }
        if (! empty($row['manager_id']) && ! BranchScope::employeeQuery($companyId)->where('id', $row['manager_id'])->exists()) {
            throw new DomainException('Manager not found.');
        }

        if ($id) {
            if (! BranchScope::employeeQuery($companyId)->where('id', $id)->exists()) {
                throw new DomainException('Employee not found.');
            }
            DB::table('hr_employees')->where('id', $id)->update($row + ['updated_at' => now()]);

            $this->audit($companyId, $id ? 'employee.update' : 'employee.create', 'employee', $id, ($id ? 'Updated' : 'Added').' employee '.($d['name'] ?? ''));
            return $id;
        }
        foreach (['employee_code', 'name', 'joined_on'] as $required) {
            if (empty($row[$required])) {
                throw new DomainException('Missing '.str_replace('_', ' ', $required).'.');
            }
        }

        $newId = DB::table('hr_employees')->insertGetId($row + [
            'company_id' => $companyId, 'status' => $row['status'] ?? 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit($companyId, 'employee.create', 'employee', $newId, 'Added employee '.($d['name'] ?? ''));

        return $newId;
    }

    /** Employee's shift rows as entered on the form. Replaces the previous set. Roster is regenerated. */
    public function saveEmployeeShifts(int $companyId, int $employeeId, array $rows): void
    {
        BranchScope::requireEmployee($companyId, $employeeId);
        if (! BranchScope::employeeQuery($companyId)->where('id', $employeeId)->exists()) {
            throw new DomainException('Employee not found.');
        }
        $clean = [];
        foreach ($rows as $i => $r) {
            $n = $i + 1;
            $shiftId = (int) ($r['shift_template_id'] ?? 0);
            if (! DB::table('hr_shift_templates')->where('company_id', $companyId)->where('id', $shiftId)->exists()) {
                throw new DomainException("Row $n: choose a shift.");
            }
            $from = (string) ($r['effective_from'] ?? '');
            $to = ! empty($r['effective_to']) ? (string) $r['effective_to'] : null;
            if ($from === '') {
                throw new DomainException("Row $n: effective-from date is required.");
            }
            if ($to !== null && $to < $from) {
                throw new DomainException("Row $n: effective-to is before effective-from.");
            }
            $days = array_values(array_unique(array_map('intval', (array) ($r['working_days'] ?? []))));
            if (! $days || array_diff($days, range(1, 7))) {
                throw new DomainException("Row $n: pick at least one working day.");
            }
            $clean[] = ['shift_template_id' => $shiftId, 'effective_from' => $from, 'effective_to' => $to, 'working_days' => $days];
        }
        // Overlapping rows would give one day two shifts.
        usort($clean, fn ($a, $b) => strcmp($a['effective_from'], $b['effective_from']));
        for ($i = 1; $i < count($clean); $i++) {
            $prevEnd = $clean[$i - 1]['effective_to'] ?? '9999-12-31';
            if ($clean[$i]['effective_from'] <= $prevEnd) {
                throw new DomainException('Shift rows overlap. Set the end date of the earlier row.');
            }
        }

        DB::transaction(function () use ($companyId, $employeeId, $clean) {
            $old = DB::table('hr_employee_shifts')->where('employee_id', $employeeId)->get(['effective_from', 'effective_to']);
            $ranges = [];
            foreach (array_merge($clean, $old->map(fn ($r) => ['effective_from' => (string) $r->effective_from, 'effective_to' => $r->effective_to ? (string) $r->effective_to : null])->all()) as $r) {
                $ranges[] = [$r['effective_from'], $r['effective_to'] ?? $this->defaultEnd($r['effective_from'])];
            }
            if ($ranges) {
                DB::table('hr_shift_assignments')->where('employee_id', $employeeId)
                    ->whereBetween('work_date', [min(array_column($ranges, 0)), max(array_column($ranges, 1))])->delete();
            }
            DB::table('hr_employee_shifts')->where('employee_id', $employeeId)->delete();

            foreach ($clean as $r) {
                DB::table('hr_employee_shifts')->insert([
                    'company_id' => $companyId, 'employee_id' => $employeeId, 'shift_template_id' => $r['shift_template_id'],
                    'effective_from' => $r['effective_from'], 'effective_to' => $r['effective_to'],
                    'working_days' => json_encode($r['working_days']), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $end = $r['effective_to'] ?? $this->defaultEnd($r['effective_from']);
                for ($d = CarbonImmutable::parse($r['effective_from']); $d->toDateString() <= $end; $d = $d->addDay()) {
                    if (! in_array($d->dayOfWeekIso, $r['working_days'], true)) {
                        continue;
                    }
                    DB::table('hr_shift_assignments')->updateOrInsert(
                        ['employee_id' => $employeeId, 'work_date' => $d->toDateString()],
                        ['company_id' => $companyId, 'shift_template_id' => $r['shift_template_id'], 'updated_at' => now(), 'created_at' => now()],
                    );
                }
            }
        });
    }

    public function employeeShifts(int $companyId, int $employeeId): array
    {
        BranchScope::requireEmployee($companyId, $employeeId);
        return DB::table('hr_employee_shifts as es')->join('hr_shift_templates as s', 's.id', '=', 'es.shift_template_id')
            ->where('es.company_id', $companyId)->where('es.employee_id', $employeeId)->orderBy('es.effective_from')
            ->get(['es.id', 'es.shift_template_id', 'es.effective_from', 'es.effective_to', 'es.working_days', 's.name as shift'])
            ->map(fn ($r) => [
                'id' => $r->id, 'shift_template_id' => $r->shift_template_id, 'shift' => $r->shift,
                'effective_from' => (string) $r->effective_from, 'effective_to' => $r->effective_to ? (string) $r->effective_to : null,
                'working_days' => json_decode((string) $r->working_days, true) ?: [],
            ])->values()->all();
    }

    /**
     * Everything on the profile page. Sensitive parts (ID, bank, salary, payslips) are included only when
     * $canSeeSensitive is true. Returns null when the employee is not in this company.
     */
    public function employeeProfile(int $companyId, int $employeeId, bool $canSeeSensitive): ?array
    {
        if (! BranchScope::allowsEmployee($companyId, $employeeId)) {
            return null;
        }
        $e = DB::table('hr_employees as e')->leftJoin('hr_employees as m', 'm.id', '=', 'e.manager_id')
            ->where('e.company_id', $companyId)->where('e.id', $employeeId)
            ->first(['e.*', 'm.name as manager_name']);
        if (! $e) {
            return null;
        }
        $employee = (array) $e;
        $employee['branch'] = $this->branchName($employee['branch_id'] ?? null);
        if (! $canSeeSensitive) {
            foreach (self::SENSITIVE_FIELDS as $f) {
                unset($employee[$f]);
            }
        }
        $year = (int) now()->year;
        $profile = [
            'employee' => $employee,
            'can_see_sensitive' => $canSeeSensitive,
            'shifts' => $this->employeeShifts($companyId, $employeeId),
            'attendance' => DB::table('hr_attendance')->where('employee_id', $employeeId)
                ->where('work_date', '>=', now()->subDays(31)->toDateString())->where('work_date', '<=', now()->toDateString())
                ->orderByDesc('work_date')->get(['work_date', 'clock_in_at', 'clock_out_at', 'worked_minutes', 'overtime_minutes', 'source'])->map(fn ($x) => (array) $x)->all(),
            'leave' => DB::table('hr_leave_requests as l')->join('hr_leave_types as t', 't.id', '=', 'l.leave_type_id')
                ->where('l.employee_id', $employeeId)->orderByDesc('l.start_date')
                ->get(['l.start_date', 'l.end_date', 'l.days', 'l.status', 't.name as leave_type'])->map(fn ($x) => (array) $x)->all(),
            'leave_balances' => array_values(array_filter($this->leaveBalances($companyId, $year),
                fn ($b) => $b['employee_code'] === $employee['employee_code'])),
        ];
        if ($canSeeSensitive) {
            $profile['salary'] = $this->salaryHistory($companyId, $employeeId);
            $profile['payslips'] = DB::table('hr_payslips as p')->join('hr_payroll_runs as r', 'r.id', '=', 'p.payroll_run_id')
                ->where('p.employee_id', $employeeId)->orderByDesc('r.period_month')
                ->get(['p.id as payslip_id', 'r.period_month', 'r.status as run_status', 'p.present_days', 'p.paid_leave_days', 'p.gross', 'p.advance_deduction', 'p.net'])
                ->map(fn ($x) => (array) $x)->all();
        }

        return $profile;
    }

    private function defaultEnd(string $from): string
    {
        return CarbonImmutable::parse($from)->addDays(365)->toDateString();
    }

    // ---- Shifts ------------------------------------------------------------------------------

    public function shiftTemplates(int $companyId): array
    {
        return DB::table('hr_shift_templates')->where('company_id', $companyId)->orderBy('start_time')->get()->all();
    }

    public function saveShiftTemplate(int $companyId, array $d, ?int $id = null): int
    {
        $branchId = $d['branch_id'] ?? null;
        if (! BranchScope::allowsBranch($branchId)) {
            throw new DomainException('Choose one of your branches.');
        }
        $row = [
            'branch_id' => $branchId, 'description' => isset($d['description']) ? trim($d['description']) ?: null : null,
            'name' => $d['name'], 'start_time' => $d['start_time'].':00', 'end_time' => $d['end_time'].':00',
            'break_minutes' => (int) ($d['break_minutes'] ?? 0), 'crosses_midnight' => $this->crossesMidnight($d['start_time'], $d['end_time']),
            'is_active' => (bool) ($d['is_active'] ?? true), 'updated_at' => now(),
        ];
        if ($id) {
            DB::table('hr_shift_templates')->where('id', $id)->update($row);

            return $id;
        }

        return DB::table('hr_shift_templates')->insertGetId($row + ['company_id' => $companyId, 'created_at' => now()]);
    }

    /** Assign a shift (or clear it with null) to an employee for every date in the range, inclusive. */
    public function assignShift(int $companyId, int $employeeId, ?int $shiftId, string $from, string $to): int
    {
        BranchScope::requireEmployee($companyId, $employeeId);
        if ($to < $from) {
            throw new DomainException('End date is before start date.');
        }
        if (! BranchScope::employeeQuery($companyId)->where('id', $employeeId)->exists()) {
            throw new DomainException('Employee not found.');
        }
        $count = 0;
        foreach ($this->dates($from, $to) as $date) {
            if ($shiftId === null) {
                $count += DB::table('hr_shift_assignments')->where('employee_id', $employeeId)->where('work_date', $date)->delete();
                continue;
            }
            DB::table('hr_shift_assignments')->updateOrInsert(
                ['employee_id' => $employeeId, 'work_date' => $date],
                ['company_id' => $companyId, 'shift_template_id' => $shiftId, 'updated_at' => now(), 'created_at' => now()],
            );
            $count++;
        }

        return $count;
    }

    public function roster(int $companyId, string $from, string $to): array
    {
        return DB::table('hr_shift_assignments as a')
            ->join('hr_employees as e', 'e.id', '=', 'a.employee_id')
            ->join('hr_shift_templates as s', 's.id', '=', 'a.shift_template_id')
            ->where('a.company_id', $companyId)->whereIn('a.employee_id', BranchScope::employeeIds($companyId))->whereBetween('a.work_date', [$from, $to])
            ->orderBy('a.work_date')->orderBy('e.name')
            ->get(['a.work_date', 'a.employee_id', 'e.name as employee', 's.id as shift_id', 's.name as shift', 's.start_time', 's.end_time'])
            ->all();
    }

    // ---- Attendance --------------------------------------------------------------------------

    /** Clock in or out now for an employee. One open session per day. */
    public function clock(int $companyId, int $employeeId, string $direction, ?CarbonImmutable $at = null, ?float $lat = null, ?float $lng = null, ?int $accuracy = null): array
    {
        BranchScope::requireEmployee($companyId, $employeeId);
        $at ??= CarbonImmutable::now();
        $date = $at->toDateString();
        [$lat, $lng, $distance, $accuracy, $flagged] = $this->checkLocation($companyId, $lat, $lng, $accuracy, $at);
        $row = DB::table('hr_attendance')->where('employee_id', $employeeId)->where('work_date', $date)->first();

        if ($direction === 'in') {
            if ($row && $row->clock_in_at && ! $row->clock_out_at) {
                throw new DomainException('Already clocked in today.');
            }
            if ($row && $row->clock_in_at) {
                throw new DomainException('Attendance for today is already recorded.');
            }
            $this->upsertAttendance($companyId, $employeeId, $date, $at->format('Y-m-d H:i:s'), null, 'clock', null);
        } else {
            if (! $row || ! $row->clock_in_at || $row->clock_out_at) {
                throw new DomainException('Not clocked in.');
            }
            $this->upsertAttendance($companyId, $employeeId, $date, $row->clock_in_at, $at->format('Y-m-d H:i:s'), 'clock', $row->note);
        }
        $this->recordEvent($companyId, $employeeId, $direction, $at->format('Y-m-d H:i:s'), 'clock', $lat, $lng, $distance, $flagged, $accuracy);

        return ['work_date' => $date];
    }

    /** Manager entry or correction. Replaces the day's record. */
    public function recordAttendance(int $companyId, int $employeeId, string $date, ?string $in, ?string $out, ?string $note): void
    {
        BranchScope::requireEmployee($companyId, $employeeId);
        if ($in && $out && $out <= $in) {
            throw new DomainException('Clock out must be after clock in.');
        }
        $this->upsertAttendance($companyId, $employeeId, $date, $in, $out, 'manual', $note);
        if ($in) {
            $this->recordEvent($companyId, $employeeId, 'in', $in, 'manual', null, null, null, false, null);
        }
        if ($out) {
            $this->recordEvent($companyId, $employeeId, 'out', $out, 'manual', null, null, null, false, null);
        }
        $this->audit($companyId, 'attendance.edit', 'attendance', $employeeId, "Manual attendance for {$date}");
    }

    private function upsertAttendance(int $companyId, int $employeeId, string $date, ?string $in, ?string $out, string $source, ?string $note): void
    {
        [$worked, $overtime] = $this->minutes($employeeId, $date, $in, $out);
        DB::table('hr_attendance')->updateOrInsert(
            ['employee_id' => $employeeId, 'work_date' => $date],
            [
                'company_id' => $companyId, 'clock_in_at' => $in, 'clock_out_at' => $out,
                'worked_minutes' => $worked, 'overtime_minutes' => $overtime, 'source' => $source,
                'note' => $note, 'updated_at' => now(), 'created_at' => now(),
            ],
        );
    }

    /** Worked minutes (less the break on a rostered shift) and overtime minutes. */
    private function minutes(int $employeeId, string $date, ?string $in, ?string $out): array
    {
        if (! $in || ! $out) {
            return [0, 0];
        }
        $worked = max(0, (int) round((strtotime($out) - strtotime($in)) / 60));
        $shift = DB::table('hr_shift_assignments as a')->join('hr_shift_templates as s', 's.id', '=', 'a.shift_template_id')
            ->where('a.employee_id', $employeeId)->where('a.work_date', $date)
            ->first(['s.start_time', 's.end_time', 's.break_minutes', 's.crosses_midnight']);

        if (! $shift) {
            return [$worked, $worked]; // unrostered work is all overtime
        }
        $length = $this->shiftLength($shift->start_time, $shift->end_time, (bool) $shift->crosses_midnight);
        $scheduled = max(0, $length - (int) $shift->break_minutes);
        $worked = max(0, $worked - (int) $shift->break_minutes);

        return [$worked, max(0, $worked - $scheduled)];
    }

    // ---- Leave -------------------------------------------------------------------------------

    public function saveLeaveType(int $companyId, array $d, ?int $id = null): int
    {
        $row = [
            'name' => $d['name'], 'is_paid' => (bool) ($d['is_paid'] ?? true),
            'annual_quota_days' => (float) ($d['annual_quota_days'] ?? 0), 'is_active' => (bool) ($d['is_active'] ?? true),
            'updated_at' => now(),
        ];
        if ($id) {
            DB::table('hr_leave_types')->where('id', $id)->update($row);

            return $id;
        }

        return DB::table('hr_leave_types')->insertGetId($row + ['company_id' => $companyId, 'created_at' => now()]);
    }

    public function requestLeave(int $companyId, int $employeeId, int $typeId, string $from, string $to, ?string $reason): int
    {
        BranchScope::requireEmployee($companyId, $employeeId);
        if ($to < $from) {
            throw new DomainException('End date is before start date.');
        }
        $type = DB::table('hr_leave_types')->where('company_id', $companyId)->where('id', $typeId)->where('is_active', true)->first();
        if (! $type) {
            throw new DomainException('Leave type not found or inactive.');
        }
        $overlap = DB::table('hr_leave_requests')->where('employee_id', $employeeId)
            ->whereIn('status', ['pending', 'approved'])->where('start_date', '<=', $to)->where('end_date', '>=', $from)->exists();
        if ($overlap) {
            throw new DomainException('Overlaps an existing pending or approved leave.');
        }
        $days = (float) (CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1);
        if ((float) $type->annual_quota_days > 0 && $type->is_paid) {
            $year = substr($from, 0, 4);
            $used = (float) DB::table('hr_leave_requests')->where('employee_id', $employeeId)->where('leave_type_id', $typeId)
                ->where('status', 'approved')->whereYear('start_date', $year)->sum('days');
            if ($used + $days > (float) $type->annual_quota_days) {
                throw new DomainException(sprintf('Exceeds the %s quota: %s of %s days already used in %s.', $type->name, $used, $type->annual_quota_days, $year));
            }
        }

        return DB::table('hr_leave_requests')->insertGetId([
            'company_id' => $companyId, 'employee_id' => $employeeId, 'leave_type_id' => $typeId,
            'start_date' => $from, 'end_date' => $to, 'days' => $days, 'reason' => $reason,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function decideLeave(int $companyId, int $id, bool $approve, int $userId): void
    {
        $affected = DB::table('hr_leave_requests')->where('company_id', $companyId)->whereIn('employee_id', BranchScope::employeeIds($companyId))->where('id', $id)->where('status', 'pending')
            ->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $userId, 'decided_at' => now(), 'updated_at' => now()]);
        if ($affected === 0) {
            throw new DomainException('Only a pending request can be decided.');
        }
        $this->audit($companyId, $approve ? 'leave.approve' : 'leave.reject', 'leave_request', $id, ($approve ? 'Approved' : 'Rejected').' leave request #'.$id);
    }

    public function cancelLeave(int $companyId, int $id): void
    {
        $affected = DB::table('hr_leave_requests')->where('company_id', $companyId)->whereIn('employee_id', BranchScope::employeeIds($companyId))->where('id', $id)->where('status', 'pending')
            ->update(['status' => 'cancelled', 'updated_at' => now()]);
        if ($affected === 0) {
            throw new DomainException('Only a pending request can be cancelled.');
        }
    }

    // ---- Salary, advances, payroll -----------------------------------------------------------

    /** Overtime basis: ordinary hourly rate = monthly salary / (working days x hours per day). */
    public const OVERTIME_WORKING_DAYS = 26;

    public const OVERTIME_HOURS_PER_DAY = 8;

    /** Hourly overtime rate derived from monthly salary, rounded to paise. */
    public static function overtimeRateFor(float $monthly): float
    {
        return round($monthly / (self::OVERTIME_WORKING_DAYS * self::OVERTIME_HOURS_PER_DAY), 2);
    }

    public function addSalary(int $companyId, int $employeeId, string $effectiveFrom, float $monthly, float $otRate): void
    {
        BranchScope::denyRestricted('Payroll');
        if ($monthly <= 0) {
            throw new DomainException('Monthly salary must be more than zero.');
        }
        // No overtime rate given (0 or blank): derive it from the monthly salary.
        if ($otRate <= 0) {
            $otRate = self::overtimeRateFor($monthly);
        }
        DB::table('hr_salary_structures')->updateOrInsert(
            ['employee_id' => $employeeId, 'effective_from' => $effectiveFrom],
            ['company_id' => $companyId, 'monthly_salary' => round($monthly, 2), 'overtime_hourly_rate' => round($otRate, 2), 'updated_at' => now(), 'created_at' => now()],
        );
    }

    public function salaryHistory(int $companyId, int $employeeId): array
    {
        BranchScope::denyRestricted('Payroll');
        return DB::table('hr_salary_structures')->where('company_id', $companyId)->where('employee_id', $employeeId)
            ->orderByDesc('effective_from')->get()->all();
    }

    public function giveAdvance(int $companyId, int $employeeId, float $amount, float $monthlyDeduction, string $givenOn): int
    {
        BranchScope::denyRestricted('Payroll');
        if ($amount <= 0 || $monthlyDeduction <= 0 || $monthlyDeduction > $amount) {
            throw new DomainException('Advance amount and monthly deduction must be positive, and the deduction cannot exceed the advance.');
        }

        return DB::table('hr_advances')->insertGetId([
            'company_id' => $companyId, 'employee_id' => $employeeId, 'amount' => round($amount, 2),
            'monthly_deduction' => round($monthlyDeduction, 2), 'balance' => round($amount, 2),
            'given_on' => $givenOn, 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function runs(int $companyId): array
    {
        BranchScope::denyRestricted('Payroll');
        return DB::table('hr_payroll_runs')->where('company_id', $companyId)->orderByDesc('period_month')->get()->all();
    }

    /** Create or recalculate the draft run for a month. Finalized runs are never recalculated. */
    public function calculateRun(int $companyId, string $month): int
    {
        BranchScope::denyRestricted('Payroll');
        $start = CarbonImmutable::parse($month.'-01')->startOfMonth();
        $end = $start->endOfMonth();
        $runId = DB::table('hr_payroll_runs')->where('company_id', $companyId)->where('period_month', $start->toDateString())->value('id');

        if ($runId && DB::table('hr_payroll_runs')->where('id', $runId)->value('status') === 'finalized') {
            throw new DomainException('This month is finalized and cannot be recalculated.');
        }
        if (! $runId) {
            $runId = DB::table('hr_payroll_runs')->insertGetId([
                'company_id' => $companyId, 'period_month' => $start->toDateString(), 'status' => 'draft',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('hr_payslips')->where('payroll_run_id', $runId)->delete();

        $total = 0.0;
        foreach (BranchScope::employeeQuery($companyId)->whereNotIn('status', ['resigned', 'terminated'])->get() as $emp) {
            $salary = DB::table('hr_salary_structures')->where('employee_id', $emp->id)->where('effective_from', '<=', $end->toDateString())
                ->orderByDesc('effective_from')->first();
            if (! $salary) {
                continue; // no salary on record: not paid this month, shown as skipped in the response
            }
            $from = $start->toDateString();
            $to = $end->toDateString();
            // Only rostered days decide base pay. Work on unrostered days is paid through overtime.
            $rosteredDates = DB::table('hr_shift_assignments')->where('employee_id', $emp->id)
                ->whereBetween('work_date', [$from, $to])->pluck('work_date')->map(fn ($d) => (string) $d)->all();
            $workedDates = array_flip(DB::table('hr_attendance')->where('employee_id', $emp->id)
                ->whereBetween('work_date', [$from, $to])->where('worked_minutes', '>', 0)->pluck('work_date')->map(fn ($d) => (string) $d)->all());
            $leaveDates = array_flip($this->paidLeaveDates($emp->id, $start, $end));
            $overtimeMinutes = (int) DB::table('hr_attendance')->where('employee_id', $emp->id)
                ->whereBetween('work_date', [$from, $to])->sum('overtime_minutes');

            $rostered = count($rosteredDates);
            $present = 0;
            $leave = 0;
            $absent = 0;
            foreach ($rosteredDates as $d) {
                if (isset($workedDates[$d])) {
                    $present++;
                } elseif (isset($leaveDates[$d])) {
                    $leave++;
                } else {
                    $absent++;
                }
            }

            $monthly = (float) $salary->monthly_salary;
            // No roster for the month: full salary is paid and the slip shows rostered_days = 0 for review.
            $base = $rostered === 0 ? $monthly : round($monthly * ($present + $leave) / $rostered, 2);
            $overtimePay = round($overtimeMinutes / 60 * (float) $salary->overtime_hourly_rate, 2);
            $gross = round($base + $overtimePay, 2);
            $advances = DB::table('hr_advances')->where('employee_id', $emp->id)->where('status', 'open')->get();
            $deduction = 0.0;
            foreach ($advances as $adv) {
                $deduction += min((float) $adv->monthly_deduction, (float) $adv->balance);
            }
            $deduction = round(min($deduction, $gross), 2);

            DB::table('hr_payslips')->insert([
                'company_id' => $companyId, 'payroll_run_id' => $runId, 'employee_id' => $emp->id,
                'rostered_days' => $rostered, 'present_days' => $present, 'paid_leave_days' => $leave,
                'absent_days' => $absent, 'monthly_salary' => $monthly, 'base_pay' => $base,
                'overtime_minutes' => $overtimeMinutes, 'overtime_pay' => $overtimePay,
                'advance_deduction' => $deduction, 'gross' => $gross, 'net' => round($gross - $deduction, 2),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $total += $gross - $deduction;
        }
        DB::table('hr_payroll_runs')->where('id', $runId)->update(['total_net' => round($total, 2), 'updated_at' => now()]);

        return $runId;
    }

    /** Lock the run and post advance recoveries. Runs once; a second call is refused. */
    public function finalizeRun(int $companyId, int $runId, int $userId): void
    {
        BranchScope::denyRestricted('Payroll');
        DB::transaction(function () use ($companyId, $runId, $userId) {
            $run = DB::table('hr_payroll_runs')->where('company_id', $companyId)->where('id', $runId)->lockForUpdate()->first();
            if (! $run) {
                throw new DomainException('Payroll run not found.');
            }
            if ($run->status === 'finalized') {
                throw new DomainException('This run is already finalized.');
            }
            $slips = DB::table('hr_payslips')->where('payroll_run_id', $runId)->get();
            foreach ($slips as $slip) {
                $remaining = (float) $slip->advance_deduction;
                foreach (DB::table('hr_advances')->where('employee_id', $slip->employee_id)->where('status', 'open')->orderBy('id')->lockForUpdate()->get() as $adv) {
                    if ($remaining <= 0) {
                        break;
                    }
                    $take = min($remaining, min((float) $adv->monthly_deduction, (float) $adv->balance));
                    $balance = round((float) $adv->balance - $take, 2);
                    DB::table('hr_advances')->where('id', $adv->id)->update([
                        'balance' => $balance, 'status' => $balance <= 0 ? 'settled' : 'open', 'updated_at' => now(),
                    ]);
                    $remaining = round($remaining - $take, 2);
                }
            }
            $this->postPayroll($companyId, $run, $userId);
            DB::table('hr_payroll_runs')->where('id', $runId)->update([
                'status' => 'finalized', 'finalized_by' => $userId, 'finalized_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public function payslips(int $companyId, int $runId): array
    {
        BranchScope::denyRestricted('Payroll');
        return DB::table('hr_payslips as p')->join('hr_employees as e', 'e.id', '=', 'p.employee_id')
            ->join('hr_payroll_runs as r', 'r.id', '=', 'p.payroll_run_id')
            ->where('r.company_id', $companyId)->where('p.payroll_run_id', $runId)
            ->orderBy('e.name')->get(['p.*', 'e.name as employee', 'e.employee_code'])->all();
    }

    /**
     * Everything the payslip template prints for one payslip. Figures are the stored payroll values, not recalculated.
     *
     * @return array<string, mixed>
     */
    public function payslipForPdf(int $companyId, int $payslipId): array
    {
        BranchScope::denyRestricted('Payroll');
        $slip = DB::table('hr_payslips as p')
            ->join('hr_payroll_runs as r', 'r.id', '=', 'p.payroll_run_id')
            ->join('hr_employees as e', 'e.id', '=', 'p.employee_id')
            ->where('p.company_id', $companyId)->where('p.id', $payslipId)
            ->first(['p.*', 'r.period_month', 'r.status as run_status', 'e.employee_code', 'e.name as employee_name',
                'e.position', 'e.department', 'e.branch_id', 'e.joined_on']);
        if (! $slip) {
            throw new DomainException('Payslip not found.');
        }

        return [
            'company' => setting('company_name') ?: config('app.name'),
            'period' => CarbonImmutable::parse($slip->period_month)->format('F Y'),
            'period_month' => (string) $slip->period_month,
            'run_status' => (string) $slip->run_status,
            'employee_name' => $slip->employee_name,
            'employee_code' => $slip->employee_code,
            'designation' => $slip->position ?: '-',
            'department' => $slip->department ?: '-',
            'branch' => $this->branchName($slip->branch_id ? (int) $slip->branch_id : null) ?: '-',
            'joined_on' => $slip->joined_on ? CarbonImmutable::parse($slip->joined_on)->format('d M Y') : '-',
            'monthly_salary' => (float) $slip->monthly_salary,
            'rostered_days' => (int) $slip->rostered_days,
            'present_days' => (int) $slip->present_days,
            'paid_leave_days' => (int) $slip->paid_leave_days,
            'absent_days' => (int) $slip->absent_days,
            'base_pay' => (float) $slip->base_pay,
            'overtime_minutes' => (int) $slip->overtime_minutes,
            'overtime_pay' => (float) $slip->overtime_pay,
            'advance_deduction' => (float) $slip->advance_deduction,
            'gross' => (float) $slip->gross,
            'net' => (float) $slip->net,
            'reference' => 'PS-'.str_pad((string) $slip->id, 6, '0', STR_PAD_LEFT),
            'generated_at' => now()->format('d M Y, H:i'),
        ];
    }


    /**
     * Leave balances for a year: entitlement (yearly quota), used (approved), pending and remaining.
     * Only leave types with a quota are listed; unlimited types have no balance.
     */
    public function leaveBalances(int $companyId, int $year): array
    {
        $from = $year.'-01-01';
        $to = $year.'-12-31';
        $types = DB::table('hr_leave_types')->where('company_id', $companyId)->where('is_active', true)
            ->where('annual_quota_days', '>', 0)->orderBy('name')->get();
        $employees = BranchScope::employeeQuery($companyId)->whereNotIn('status', ['resigned', 'terminated'])
            ->orderBy('name')->get(['id', 'name', 'employee_code']);

        $rows = [];
        foreach ($employees as $e) {
            foreach ($types as $t) {
                $sum = fn (string $status) => (float) DB::table('hr_leave_requests')->where('employee_id', $e->id)
                    ->where('leave_type_id', $t->id)->where('status', $status)->whereBetween('start_date', [$from, $to])->sum('days');
                $used = $sum('approved');
                $quota = (float) $t->annual_quota_days;
                $rows[] = [
                    'employee' => $e->name, 'employee_code' => $e->employee_code, 'leave_type' => $t->name,
                    'quota' => $quota, 'used' => round($used, 2), 'pending' => round($sum('pending'), 2),
                    'remaining' => round($quota - $used, 2),
                ];
            }
        }

        return $rows;
    }

    /**
     * Post the month's payroll: Dr salaries and wages (gross), Cr salary payable (net),
     * Cr employee advances (recoveries). Idempotent per run. Needs the standard chart loaded.
     */
    private function postPayroll(int $companyId, object $run, int $userId): void
    {
        $totals = DB::table('hr_payslips')->where('payroll_run_id', $run->id)
            ->selectRaw('COALESCE(SUM(gross),0) AS gross, COALESCE(SUM(net),0) AS net, COALESCE(SUM(advance_deduction),0) AS deduction')->first();
        if ((float) $totals->gross <= 0) {
            return;
        }
        if (! class_exists(\Modules\Accounting\Services\AccountingService::class)) {
            throw new DomainException('The Accounting module is needed to post payroll.');
        }
        $acc = app(\Modules\Accounting\Services\AccountingService::class);
        $codes = DB::table('acc_accounts')->where('company_id', $companyId)->whereIn('code', ['5200', '2200', '1400'])->pluck('id', 'code');
        foreach (['5200', '2200'] as $code) {
            if (! isset($codes[$code])) {
                throw new DomainException('Load the standard chart of accounts first (Accounts → Chart of accounts). Account '.$code.' is missing.');
            }
        }
        if (! isset($codes['1400'])) {
            $codes['1400'] = $acc->saveAccount($companyId, ['code' => '1400', 'name' => 'Employee advances', 'type' => 'asset']);
        }
        $lines = [
            ['account_id' => $codes['5200'], 'debit' => (float) $totals->gross, 'memo' => 'Salaries and wages'],
            ['account_id' => $codes['2200'], 'credit' => (float) $totals->net, 'memo' => 'Net salary payable'],
        ];
        if ((float) $totals->deduction > 0) {
            $lines[] = ['account_id' => $codes['1400'], 'credit' => (float) $totals->deduction, 'memo' => 'Advance recoveries'];
        }
        $end = CarbonImmutable::parse($run->period_month)->endOfMonth()->toDateString();
        $acc->post($companyId, $end, 'Payroll '.substr((string) $run->period_month, 0, 7), $lines, $userId, 'payroll', 'hrms-payroll-run-'.$run->id);
    }

    /** Headline numbers for the HRMS dashboard. */
    public function dashboard(int $companyId): array
    {
        $today = now()->toDateString();
        $lastRun = BranchScope::restricted() ? null : DB::table('hr_payroll_runs')->where('company_id', $companyId)->orderByDesc('period_month')->first(['id', 'period_month', 'status', 'total_net']);

        return [
            'active_employees' => (int) BranchScope::employeeQuery($companyId)->whereNotIn('status', ['resigned', 'terminated'])->count(),
            'clocked_in_now' => (int) DB::table('hr_attendance')->where('company_id', $companyId)->whereIn('employee_id', BranchScope::employeeIds($companyId))->where('work_date', $today)
                ->whereNotNull('clock_in_at')->whereNull('clock_out_at')->count(),
            'rostered_today' => (int) DB::table('hr_shift_assignments')->where('company_id', $companyId)->whereIn('employee_id', BranchScope::employeeIds($companyId))->where('work_date', $today)->count(),
            'leave_pending' => (int) DB::table('hr_leave_requests')->where('company_id', $companyId)->whereIn('employee_id', BranchScope::employeeIds($companyId))->where('status', 'pending')->count(),
            'holidays_this_year' => (int) DB::table('hr_holidays')->where('company_id', $companyId)
                ->whereYear('holiday_date', now()->year)->count(),
            'last_payroll' => $lastRun ? [
                'id' => (int) $lastRun->id,
                'month' => substr((string) $lastRun->period_month, 0, 7),
                'status' => $lastRun->status,
                'total_net' => round((float) $lastRun->total_net, 2),
            ] : null,
        ];
    }

    /** Leave report for a date range: per employee and leave type, requests and days by status. */
    public function leaveReport(int $companyId, string $from, string $to): array
    {
        $rows = DB::table('hr_leave_requests as l')
            ->join('hr_employees as e', 'e.id', '=', 'l.employee_id')
            ->join('hr_leave_types as t', 't.id', '=', 'l.leave_type_id')
            ->where('l.company_id', $companyId)->whereIn('l.employee_id', BranchScope::employeeIds($companyId))->whereBetween('l.start_date', [$from, $to])
            ->groupBy('e.id', 'e.name', 'e.employee_code', 't.id', 't.name')
            ->orderBy('e.name')->orderBy('t.name')
            ->get([
                'e.name as employee', 'e.employee_code', 't.name as leave_type',
                DB::raw('COUNT(*) as requests'),
                DB::raw("COALESCE(SUM(CASE WHEN l.status = 'approved' THEN l.days ELSE 0 END),0) as approved_days"),
                DB::raw("COALESCE(SUM(CASE WHEN l.status = 'pending' THEN l.days ELSE 0 END),0) as pending_days"),
                DB::raw("SUM(CASE WHEN l.status = 'rejected' THEN 1 ELSE 0 END) as rejected"),
            ]);

        return $rows->map(fn ($r) => [
            'employee' => $r->employee, 'employee_code' => $r->employee_code, 'leave_type' => $r->leave_type,
            'requests' => (int) $r->requests, 'approved_days' => round((float) $r->approved_days, 2),
            'pending_days' => round((float) $r->pending_days, 2), 'rejected' => (int) $r->rejected,
        ])->values()->all();
    }

    /**
     * Attendance summary for a month, per employee. Rostered days without work or approved leave are absent,
     * the same rule the payroll run uses. A day is late when clock-in is after shift start plus the grace minutes.
     */
    public function attendanceReport(int $companyId, string $month): array
    {
        $start = CarbonImmutable::parse($month.'-01')->startOfMonth();
        $end = $start->endOfMonth();
        $from = $start->toDateString();
        $to = $end->toDateString();
        $grace = (int) (DB::table('hr_attendance_policies')->where('company_id', $companyId)->value('grace_minutes') ?? 0);
        $out = [];

        foreach (BranchScope::employeeQuery($companyId)->whereNotIn('status', ['resigned', 'terminated'])->orderBy('name')->get(['id', 'name', 'employee_code']) as $e) {
            $rostered = DB::table('hr_shift_assignments as a')->join('hr_shift_templates as s', 's.id', '=', 'a.shift_template_id')
                ->where('a.employee_id', $e->id)->whereBetween('a.work_date', [$from, $to])
                ->get(['a.work_date', 's.start_time']);
            $startBy = [];
            foreach ($rostered as $r) {
                $startBy[(string) $r->work_date] = (string) $r->start_time;
            }
            $worked = DB::table('hr_attendance')->where('employee_id', $e->id)->whereBetween('work_date', [$from, $to])
                ->where('worked_minutes', '>', 0)->get(['work_date', 'clock_in_at', 'worked_minutes', 'overtime_minutes']);
            $workedBy = [];
            foreach ($worked as $w) {
                $workedBy[(string) $w->work_date] = $w;
            }
            $leaveDates = $this->approvedLeaveDates($e->id, $start, $end);

            $present = 0;
            $absent = 0;
            $late = 0;
            $onLeave = 0;
            foreach (array_keys($startBy) as $d) {
                if (isset($workedBy[$d])) {
                    $present++;
                    $in = $workedBy[$d]->clock_in_at ? substr((string) $workedBy[$d]->clock_in_at, 11, 8) : null;
                    $limit = date('H:i:s', strtotime($startBy[$d]) + $grace * 60);
                    if ($in !== null && $in > $limit) {
                        $late++;
                    }
                } elseif (isset($leaveDates[$d])) {
                    $onLeave++;
                } else {
                    $absent++;
                }
            }
            $out[] = [
                'employee' => $e->name, 'employee_code' => $e->employee_code,
                'rostered_days' => count($startBy), 'present_days' => $present, 'leave_days' => $onLeave,
                'absent_days' => $absent, 'late_days' => $late,
                'worked_hours' => round($worked->sum('worked_minutes') / 60, 2),
                'overtime_hours' => round($worked->sum('overtime_minutes') / 60, 2),
            ];
        }

        return $out;
    }

    /** Dates in the month covered by any approved leave (paid or unpaid). Keys are dates. */
    private function approvedLeaveDates(int $employeeId, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $dates = [];
        $rows = DB::table('hr_leave_requests')->where('employee_id', $employeeId)->where('status', 'approved')
            ->where('start_date', '<=', $end->toDateString())->where('end_date', '>=', $start->toDateString())
            ->get(['start_date', 'end_date']);
        foreach ($rows as $r) {
            $from = max((string) $r->start_date, $start->toDateString());
            $to = min((string) $r->end_date, $end->toDateString());
            foreach ($this->dates($from, $to) as $d) {
                $dates[$d] = true;
            }
        }

        return $dates;
    }

    // ---- Attendance events, geofences, overtime, policy, audit ---------------------------------

    /** Writes an audit row for a change. The signed-in user is recorded when there is one. */
    public function audit(int $companyId, string $action, string $subject, ?int $subjectId, string $summary): void
    {
        DB::table('hr_audit_logs')->insert([
            'company_id' => $companyId, 'user_id' => auth()->id(), 'action' => $action, 'subject' => $subject,
            'subject_id' => $subjectId, 'summary' => mb_substr($summary, 0, 255), 'created_at' => now(),
        ]);
    }

    public function auditLogs(int $companyId, int $limit = 200): array
    {
        BranchScope::denyRestricted('The audit log');
        return DB::table('hr_audit_logs')->where('company_id', $companyId)->orderByDesc('id')->limit($limit)->get()->all();
    }

    /** Clock and manual entries, newest first, for a date range. */
    public function events(int $companyId, string $from, string $to, ?int $employeeId = null): array
    {
        $q = DB::table('hr_attendance_events as v')->join('hr_employees as e', 'e.id', '=', 'v.employee_id')
            ->where('v.company_id', $companyId)->whereIn('v.employee_id', BranchScope::employeeIds($companyId))->whereBetween('v.occurred_at', [$from.' 00:00:00', $to.' 23:59:59']);
        if ($employeeId) {
            $q->where('v.employee_id', $employeeId);
        }

        return $q->orderByDesc('v.occurred_at')->limit(500)
            ->get(['v.id', 'e.name as employee', 'v.event_type', 'v.occurred_at', 'v.source', 'v.latitude', 'v.longitude', 'v.distance_m', 'v.flagged', 'v.accuracy_m'])->all();
    }

    public function geofences(int $companyId): array
    {
        return array_map(fn ($f) => [
            'id' => $f->id, 'name' => $f->name, 'branch_id' => $f->branch_id, 'branch' => $this->branchName($f->branch_id),
            'scope_type' => $f->scope_type, 'priority' => (int) $f->priority,
            'active_days' => $f->active_days === null ? null : json_decode((string) $f->active_days, true),
            'on_violation' => $f->on_violation, 'grace_distance_m' => (int) $f->grace_distance_m,
            'min_accuracy_m' => (int) $f->min_accuracy_m, 'block_mock_location' => (bool) $f->block_mock_location,
            'latitude' => (float) $f->latitude, 'longitude' => (float) $f->longitude, 'radius_m' => (int) $f->radius_m,
            'is_active' => (bool) $f->is_active,
        ], DB::table('hr_geofences')->where('company_id', $companyId)->orderBy('priority')->orderBy('name')->get()->all());
    }

    /** Branches to pick from on the geofence form. */
    public function branches(): array
    {
        return array_map(fn ($b) => ['id' => $b->id, 'name' => $this->branchName($b->id)],
            DB::table('branches')->when(BranchScope::restricted(), fn ($q) => $q->whereIn('id', BranchScope::branchIds()))->orderBy('id')->get(['id'])->all());
    }

    private function branchName(?int $branchId): ?string
    {
        if (! $branchId) {
            return null;
        }
        $raw = DB::table('branches')->where('id', $branchId)->value('name');
        $names = json_decode((string) $raw, true);

        return is_array($names) ? (string) (reset($names) ?: null) : (string) $raw;
    }

    public function saveGeofence(int $companyId, array $d, ?int $id = null): int
    {
        if (($d['scope_type'] ?? 'global') === 'branch' && empty($d['branch_id'])) {
            throw new DomainException('Choose a branch for a branch geofence.');
        }
        if (! empty($d['branch_id']) && ! DB::table('branches')->where('id', $d['branch_id'])->exists()) {
            throw new DomainException('Branch not found.');
        }
        $days = empty($d['active_days']) ? null : json_encode(array_values(array_unique(array_map('intval', $d['active_days']))));
        $data = [
            'name' => $d['name'], 'branch_id' => $d['branch_id'] ?? null, 'scope_type' => $d['scope_type'] ?? 'global',
            'priority' => $d['priority'] ?? 100, 'active_days' => $days,
            'on_violation' => $d['on_violation'] ?? 'reject', 'grace_distance_m' => $d['grace_distance_m'] ?? 5,
            'min_accuracy_m' => $d['min_accuracy_m'] ?? 30, 'block_mock_location' => (bool) ($d['block_mock_location'] ?? false),
            'latitude' => $d['latitude'], 'longitude' => $d['longitude'], 'radius_m' => $d['radius_m'],
            'is_active' => (bool) ($d['is_active'] ?? true), 'updated_at' => now(),
        ];
        if ($id) {
            if (! DB::table('hr_geofences')->where('company_id', $companyId)->where('id', $id)->exists()) {
                throw new DomainException('Geofence not found.');
            }
            DB::table('hr_geofences')->where('company_id', $companyId)->where('id', $id)->update($data);
        } else {
            $data['company_id'] = $companyId;
            $data['created_at'] = now();
            $id = DB::table('hr_geofences')->insertGetId($data);
        }
        $this->audit($companyId, 'geofence.save', 'geofence', $id, "Saved geofence {$d['name']} (radius {$d['radius_m']} m, {$data['on_violation']} on violation)");

        return $id;
    }

    /** Overtime requests in a date range. Approved requests are reported; payroll still pays overtime from clock times. */
    public function overtimeRequests(int $companyId, string $from, string $to): array
    {
        return DB::table('hr_overtime_requests as o')->join('hr_employees as e', 'e.id', '=', 'o.employee_id')
            ->where('o.company_id', $companyId)->whereIn('o.employee_id', BranchScope::employeeIds($companyId))->whereBetween('o.work_date', [$from, $to])
            ->orderByDesc('o.work_date')->orderByDesc('o.id')
            ->get(['o.*', 'e.name as employee'])->all();
    }

    public function requestOvertime(int $companyId, int $employeeId, string $date, int $minutes, ?string $reason): int
    {
        BranchScope::requireEmployee($companyId, $employeeId);
        if (! BranchScope::employeeQuery($companyId)->where('id', $employeeId)->exists()) {
            throw new DomainException('Choose an employee.');
        }
        if ($minutes <= 0) {
            throw new DomainException('Overtime minutes must be more than zero.');
        }
        $exists = DB::table('hr_overtime_requests')->where('employee_id', $employeeId)->where('work_date', $date)
            ->whereIn('status', ['pending', 'approved'])->exists();
        if ($exists) {
            throw new DomainException('A pending or approved overtime request already exists for that day.');
        }

        return DB::table('hr_overtime_requests')->insertGetId([
            'company_id' => $companyId, 'employee_id' => $employeeId, 'work_date' => $date, 'minutes' => $minutes,
            'reason' => $reason, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function decideOvertime(int $companyId, int $id, bool $approve): void
    {
        $row = DB::table('hr_overtime_requests as o')->join('hr_employees as e', 'e.id', '=', 'o.employee_id')
            ->where('o.company_id', $companyId)->whereIn('o.employee_id', BranchScope::employeeIds($companyId))->where('o.id', $id)->first(['o.*', 'e.name as employee']);
        if (! $row) {
            throw new DomainException('Overtime request not found.');
        }
        if ($row->status !== 'pending') {
            throw new DomainException('Only a pending request can be decided.');
        }
        DB::table('hr_overtime_requests')->where('id', $id)->update([
            'status' => $approve ? 'approved' : 'rejected', 'decided_by' => auth()->id(), 'decided_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit($companyId, $approve ? 'overtime.approve' : 'overtime.reject', 'overtime_request', $id,
            ($approve ? 'Approved' : 'Rejected')." {$row->minutes} min overtime for {$row->employee} on {$row->work_date}");
    }

    public function attendancePolicy(int $companyId): array
    {
        return ['grace_minutes' => (int) (DB::table('hr_attendance_policies')->where('company_id', $companyId)->value('grace_minutes') ?? 0)];
    }

    public function saveAttendancePolicy(int $companyId, int $graceMinutes): void
    {
        DB::table('hr_attendance_policies')->updateOrInsert(
            ['company_id' => $companyId],
            ['grace_minutes' => $graceMinutes, 'created_at' => now(), 'updated_at' => now()],
        );
        $this->audit($companyId, 'policy.save', 'attendance_policy', null, "Late grace set to {$graceMinutes} min");
    }

    /**
     * Geofence rule for one punch. Only fences active today count. With none applicable, the punch is not
     * location-checked. Otherwise the punch must be inside a fence (radius plus grace distance) and the GPS
     * reading must be at least as accurate as that fence's limit. A violation on a fence set to "reject"
     * refuses the punch; "flag" records it and lets it through.
     * Returns [latitude, longitude, distance to the matched fence, accuracy, flagged].
     */
    private function checkLocation(int $companyId, ?float $lat, ?float $lng, ?int $accuracy, CarbonImmutable $at): array
    {
        $today = (int) $at->dayOfWeekIso;
        $fences = DB::table('hr_geofences')->where('company_id', $companyId)->where('is_active', true)
            ->orderBy('priority')->orderBy('id')->get()
            ->filter(fn ($f) => $f->active_days === null || in_array($today, json_decode((string) $f->active_days, true) ?? [], true))
            ->values();
        if ($fences->isEmpty()) {
            return [$lat, $lng, null, $accuracy, false];
        }

        $violations = []; // [mode, message]
        $matched = null;
        $matchedDistance = null;
        $nearest = null;
        if ($lat === null || $lng === null) {
            $violations[] = [$fences->contains(fn ($f) => $f->on_violation === 'reject') ? 'reject' : 'flag',
                'Location is needed to clock in or out. Allow location access in the browser and try again.'];
        } else {
            foreach ($fences as $f) {
                $d = $this->distanceM($lat, $lng, (float) $f->latitude, (float) $f->longitude);
                if ($nearest === null || $d < $nearest['d']) {
                    $nearest = ['d' => $d, 'name' => $f->name];
                }
                if ($matched === null && $d <= (int) $f->radius_m + (int) $f->grace_distance_m) {
                    $matched = $f;
                    $matchedDistance = $d;
                }
            }
            if ($matched === null) {
                $violations[] = [$fences->contains(fn ($f) => $f->on_violation === 'reject') ? 'reject' : 'flag',
                    "Outside the allowed areas. Nearest is {$nearest['name']}, {$nearest['d']} m away."];
            } elseif ($accuracy !== null && (int) $matched->min_accuracy_m > 0 && $accuracy > (int) $matched->min_accuracy_m) {
                $violations[] = [$matched->on_violation === 'reject' ? 'reject' : 'flag',
                    "GPS accuracy is {$accuracy} m, worse than the {$matched->min_accuracy_m} m allowed at {$matched->name}."];
            }
        }

        foreach ($violations as [$mode, $message]) {
            if ($mode === 'reject') {
                throw new DomainException($message);
            }
        }

        return [$lat, $lng, $matchedDistance, $accuracy, $violations !== []];
    }

    private function distanceM(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return (int) round(2 * 6371000 * asin(min(1, sqrt($a))));
    }

    private function recordEvent(int $companyId, int $employeeId, string $type, string $at, string $source, ?float $lat, ?float $lng, ?int $distance, bool $flagged = false, ?int $accuracy = null): void
    {
        DB::table('hr_attendance_events')->insert([
            'company_id' => $companyId, 'employee_id' => $employeeId, 'event_type' => $type, 'occurred_at' => $at,
            'source' => $source, 'latitude' => $lat, 'longitude' => $lng, 'distance_m' => $distance,
            'flagged' => $flagged, 'accuracy_m' => $accuracy, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ---- helpers ----------------------------------------------------------------------------

    /** Dates inside the month covered by approved paid leave. */
    private function paidLeaveDates(int $employeeId, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $dates = [];
        $rows = DB::table('hr_leave_requests as l')->join('hr_leave_types as t', 't.id', '=', 'l.leave_type_id')
            ->where('l.employee_id', $employeeId)->where('l.status', 'approved')->where('t.is_paid', true)
            ->where('l.start_date', '<=', $end->toDateString())->where('l.end_date', '>=', $start->toDateString())
            ->get(['l.start_date', 'l.end_date']);
        foreach ($rows as $r) {
            $from = max((string) $r->start_date, $start->toDateString());
            $to = min((string) $r->end_date, $end->toDateString());
            foreach ($this->dates($from, $to) as $d) {
                $dates[] = $d;
            }
        }

        return array_values(array_unique($dates));
    }

    private function dates(string $from, string $to): array
    {
        $out = [];
        $d = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);
        if ($d->diffInDays($end) > 366) {
            throw new DomainException('Assign at most one year at a time.');
        }
        for (; $d <= $end; $d = $d->addDay()) {
            $out[] = $d->toDateString();
        }

        return $out;
    }

    private function crossesMidnight(string $start, string $end): bool
    {
        return $end <= $start;
    }

    private function shiftLength(string $start, string $end, bool $crosses): int
    {
        $s = strtotime('2000-01-01 '.$start);
        $e = strtotime('2000-01-01 '.$end) + ($crosses ? 86400 : 0);

        return max(0, (int) round(($e - $s) / 60));
    }
}
