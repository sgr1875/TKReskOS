<?php

namespace Modules\Hrms\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Attendance and leave insights for the HRMS dashboard: today's counts, a day-by-day trend, shift coverage,
 * attendance exceptions, leave starting soon and leave days by type.
 *
 * Rules match attendanceReport() and the payroll run: a rostered day with no clock-in and no approved leave is
 * absent; a clock-in after shift start plus the policy grace minutes is late; leave covering the day is on leave.
 * Someone who clocked in is counted as present even if they also have leave that day.
 */
class WorkforceInsightsService
{
    private const MAX_RANGE_DAYS = 62;

    public function insights(int $companyId, string $date, string $from, string $to): array
    {
        $start = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);
        if ($start->diffInDays($end) > self::MAX_RANGE_DAYS) {
            $start = $end->subDays(self::MAX_RANGE_DAYS);
        }

        $people = BranchScope::employeeQuery($companyId)->whereNotIn('status', ['resigned', 'terminated'])->get(['id', 'name', 'department']);
        $scope = $people->pluck('name', 'id');
        $dept = $people->mapWithKeys(fn ($r) => [(int) $r->id => (string) ($r->department ?: 'No department')]);
        $ids = $people->pluck('id')->map(fn ($v) => (int) $v)->all();
        $grace = (int) (DB::table('hr_attendance_policies')->where('company_id', $companyId)->value('grace_minutes') ?? 0);

        $assign = $this->assignments($companyId, $ids, $start, $end);
        $att = $this->attendance($ids, $start, $end);
        $leave = $this->leaveDays($companyId, $ids, $start, $end);

        $trend = [];
        for ($d = $start; $d->lte($end); $d = $d->addDay()) {
            $trend[] = ['date' => $d->toDateString()] + $this->dayCounts($d->toDateString(), $assign, $att, $leave, $grace);
        }

        $dayCounts = $this->dayCounts($date, $assign, $att, $leave, $grace);

        return [
            'date' => $date,
            'range' => ['from' => $start->toDateString(), 'to' => $end->toDateString()],
            'employees_in_scope' => count($ids),
            'today' => $dayCounts + [
                'total' => count($ids),
                'overtime_hours' => $this->overtimeHours($companyId, $ids, $start, $end),
                'pending_leave' => (int) DB::table('hr_leave_requests')->where('company_id', $companyId)
                    ->whereIn('employee_id', $ids)->where('status', 'pending')->count(),
            ],
            'trend' => $trend,
            'shift_coverage' => $this->shiftCoverage($date, $assign, $att, $grace),
            'exceptions' => $this->exceptions($date, $assign, $att, $leave, $grace, $scope),
            'upcoming_leave' => $this->upcomingLeave($companyId, $ids, CarbonImmutable::parse($date)),
            'leave_by_type' => $this->leaveByType($companyId, $ids, $start, $end),
            'widgets' => $this->extras($companyId, $ids, $dept, $date, $start, $end, $assign, $att, $leave, $grace, $scope),
        ];
    }

    /** @return array<string, array<int, array{shift: string, start: string}>> date => employee_id => shift */
    private function assignments(int $companyId, array $ids, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $out = [];
        DB::table('hr_shift_assignments as a')->join('hr_shift_templates as s', 's.id', '=', 'a.shift_template_id')
            ->where('a.company_id', $companyId)->whereIn('a.employee_id', $ids)
            ->whereBetween('a.work_date', [$start->toDateString(), $end->toDateString()])
            ->get(['a.employee_id', 'a.work_date', 's.name', 's.start_time'])
            ->each(function ($r) use (&$out) {
                $out[(string) $r->work_date][(int) $r->employee_id] = ['shift' => (string) $r->name, 'start' => substr((string) $r->start_time, 0, 5)];
            });

        return $out;
    }

    /** @return array<string, array<int, array{in: ?string, worked: int}>> */
    private function attendance(array $ids, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $out = [];
        DB::table('hr_attendance')->whereIn('employee_id', $ids)
            ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
            ->get(['employee_id', 'work_date', 'clock_in_at', 'worked_minutes'])
            ->each(function ($r) use (&$out) {
                $out[(string) $r->work_date][(int) $r->employee_id] = ['in' => $r->clock_in_at ? (string) $r->clock_in_at : null, 'worked' => (int) $r->worked_minutes];
            });

        return $out;
    }

    /** @return array<string, array<int, string>> date => employee_id => leave type name, for approved leave */
    private function leaveDays(int $companyId, array $ids, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $out = [];
        DB::table('hr_leave_requests as l')->join('hr_leave_types as t', 't.id', '=', 'l.leave_type_id')
            ->where('l.company_id', $companyId)->whereIn('l.employee_id', $ids)->where('l.status', 'approved')
            ->where('l.start_date', '<=', $end->toDateString())->where('l.end_date', '>=', $start->toDateString())
            ->get(['l.employee_id', 'l.start_date', 'l.end_date', 't.name'])
            ->each(function ($r) use (&$out, $start, $end) {
                $from = CarbonImmutable::parse($r->start_date)->max($start);
                $to = CarbonImmutable::parse($r->end_date)->min($end);
                for ($d = $from; $d->lte($to); $d = $d->addDay()) {
                    $out[$d->toDateString()][(int) $r->employee_id] = (string) $r->name;
                }
            });

        return $out;
    }

    /** Present, late, absent and on-leave counts for one day. */
    private function dayCounts(string $date, array $assign, array $att, array $leave, int $grace): array
    {
        $c = ['present' => 0, 'late' => 0, 'absent' => 0, 'on_leave' => 0];
        $rostered = $assign[$date] ?? [];
        $marks = $att[$date] ?? [];
        $onLeave = $leave[$date] ?? [];

        foreach (array_unique(array_merge(array_keys($rostered), array_keys($marks), array_keys($onLeave))) as $emp) {
            if ($this->isPresent($marks[$emp] ?? null)) {
                $c['present']++;
                if ($this->isLate($date, $rostered[$emp] ?? null, $marks[$emp], $grace)) {
                    $c['late']++;
                }
            } elseif (isset($onLeave[$emp])) {
                $c['on_leave']++;
            } elseif (isset($rostered[$emp])) {
                $c['absent']++;
            }
        }

        return $c;
    }

    private function isPresent(?array $mark): bool
    {
        return $mark !== null && ($mark['in'] !== null || $mark['worked'] > 0);
    }

    private function isLate(string $date, ?array $shift, ?array $mark, int $grace): bool
    {
        if ($shift === null || $mark === null || $mark['in'] === null) {
            return false;
        }
        $due = CarbonImmutable::parse($date.' '.$shift['start'])->addMinutes($grace);

        return CarbonImmutable::parse($mark['in'])->greaterThan($due);
    }

    private function shiftCoverage(string $date, array $assign, array $att, int $grace): array
    {
        $groups = [];
        foreach ($assign[$date] ?? [] as $emp => $shift) {
            $key = $shift['shift'].' '.$shift['start'];
            $groups[$key] ??= ['shift' => $shift['shift'], 'start' => $shift['start'], 'scheduled' => 0, 'covered' => 0];
            $groups[$key]['scheduled']++;
            if ($this->isPresent($att[$date][$emp] ?? null)) {
                $groups[$key]['covered']++;
            }
        }
        foreach ($groups as $k => $g) {
            $groups[$k]['coverage'] = $g['scheduled'] > 0 ? round(100 * $g['covered'] / $g['scheduled'], 1) : 0.0;
        }

        return array_values($groups);
    }

    /** Absent and late people for the day. Absent first. */
    private function exceptions(string $date, array $assign, array $att, array $leave, int $grace, $scope): array
    {
        $rows = [];
        foreach ($assign[$date] ?? [] as $emp => $shift) {
            $mark = $att[$date][$emp] ?? null;
            $name = (string) ($scope[$emp] ?? '');
            if (! $this->isPresent($mark) && ! isset($leave[$date][$emp])) {
                $rows[] = ['employee' => $name, 'shift' => $shift['shift'], 'status' => 'Absent', 'severity' => 'high'];
            } elseif ($this->isPresent($mark) && $this->isLate($date, $shift, $mark, $grace)) {
                $due = CarbonImmutable::parse($date.' '.$shift['start'])->addMinutes($grace);
                $mins = (int) abs(CarbonImmutable::parse($mark['in'])->diffInMinutes($due));
                $rows[] = ['employee' => $name, 'shift' => $shift['shift'], 'status' => 'Late by '.$mins.' min', 'severity' => 'medium'];
            }
        }
        usort($rows, fn ($a, $b) => ($a['severity'] === 'high' ? 0 : 1) <=> ($b['severity'] === 'high' ? 0 : 1) ?: strcmp($a['employee'], $b['employee']));

        return array_slice($rows, 0, 30);
    }

    /** Approved leave that starts in the seven days after the reference date. */
    private function upcomingLeave(int $companyId, array $ids, CarbonImmutable $ref): array
    {
        return DB::table('hr_leave_requests as l')->join('hr_leave_types as t', 't.id', '=', 'l.leave_type_id')
            ->join('hr_employees as e', 'e.id', '=', 'l.employee_id')
            ->where('l.company_id', $companyId)->whereIn('l.employee_id', $ids)->where('l.status', 'approved')
            ->whereBetween('l.start_date', [$ref->addDay()->toDateString(), $ref->addDays(7)->toDateString()])
            ->orderBy('l.start_date')->limit(20)
            ->get(['e.name as employee', 't.name as leave_type', 'l.start_date', 'l.end_date', 'l.days'])
            ->map(fn ($r) => [
                'employee' => $r->employee, 'leave_type' => $r->leave_type,
                'start_date' => (string) $r->start_date, 'end_date' => (string) $r->end_date, 'days' => (float) $r->days,
            ])->values()->all();
    }

    /** Approved leave days by type for requests that start in the range. */
    private function leaveByType(int $companyId, array $ids, CarbonImmutable $start, CarbonImmutable $end): array
    {
        return DB::table('hr_leave_requests as l')->join('hr_leave_types as t', 't.id', '=', 'l.leave_type_id')
            ->where('l.company_id', $companyId)->whereIn('l.employee_id', $ids)->where('l.status', 'approved')
            ->whereBetween('l.start_date', [$start->toDateString(), $end->toDateString()])
            ->groupBy('t.id', 't.name')
            ->get(['t.name as leave_type', DB::raw('COUNT(*) as requests'), DB::raw('SUM(l.days) as days')])
            ->map(fn ($r) => ['leave_type' => $r->leave_type, 'requests' => (int) $r->requests, 'days' => round((float) $r->days, 2)])
            ->values()->all();
    }

    private function overtimeHours(int $companyId, array $ids, CarbonImmutable $start, CarbonImmutable $end): float
    {
        $minutes = (int) DB::table('hr_overtime_requests')->where('company_id', $companyId)->whereIn('employee_id', $ids)
            ->where('status', 'approved')->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
            ->sum('minutes');

        return round($minutes / 60, 1);
    }

    /**
     * Widgets that are off by default on the dashboard: leave and overtime counts, attendance completion,
     * incomplete clock-outs, and the department and trend breakdowns.
     */
    private function extras(int $companyId, array $ids, $dept, string $date, CarbonImmutable $start, CarbonImmutable $end, array $assign, array $att, array $leave, int $grace, $scope): array
    {
        $from = $start->toDateString();
        $to = $end->toDateString();

        $activeLeave = [];
        foreach ($leave[$date] ?? [] as $emp => $type) {
            $activeLeave[] = ['employee' => (string) ($scope[$emp] ?? ''), 'leave_type' => $type];
        }

        $leaveQ = DB::table('hr_leave_requests as l')->join('hr_leave_types as t', 't.id', '=', 'l.leave_type_id')
            ->where('l.company_id', $companyId)->whereIn('l.employee_id', $ids)->whereBetween('l.start_date', [$from, $to]);
        $leaveStatus = (clone $leaveQ)->groupBy('l.status')->selectRaw('l.status, COUNT(*) as n, SUM(l.days) as d')->get()->keyBy('status');

        $paidVsUnpaid = (clone $leaveQ)->where('l.status', 'approved')->groupBy('t.is_paid')
            ->selectRaw('t.is_paid, SUM(l.days) as d')->get()
            ->mapWithKeys(fn ($r) => [$r->is_paid ? 'paid' : 'unpaid' => round((float) $r->d, 2)]);

        $marks = DB::table('hr_attendance as a')->join('hr_employees as e', 'e.id', '=', 'a.employee_id')
            ->whereIn('a.employee_id', $ids)->whereBetween('a.work_date', [$from, $to])->whereNotNull('a.clock_in_at');
        $records = (clone $marks)->count();
        $completed = (clone $marks)->whereNotNull('a.clock_out_at')->count();
        $incomplete = (clone $marks)->whereNull('a.clock_out_at')->orderByDesc('a.work_date')->limit(30)
            ->get(['e.name', 'a.work_date', 'a.clock_in_at'])
            ->map(fn ($r) => ['employee' => (string) $r->name, 'work_date' => (string) $r->work_date, 'clock_in_at' => (string) $r->clock_in_at])
            ->values()->all();

        $overtimeQ = DB::table('hr_overtime_requests')->where('company_id', $companyId)->whereIn('employee_id', $ids)
            ->whereBetween('work_date', [$from, $to]);
        $overtimeTrend = (clone $overtimeQ)->where('status', 'approved')->groupBy('work_date')
            ->selectRaw('work_date, SUM(minutes) as m')->orderBy('work_date')->get()
            ->map(fn ($r) => ['date' => (string) $r->work_date, 'hours' => round($r->m / 60, 1)])->values()->all();
        $overtimeByDept = [];
        (clone $overtimeQ)->where('status', 'approved')->get(['employee_id', 'minutes'])->each(function ($r) use (&$overtimeByDept, $dept) {
            $name = $dept[(int) $r->employee_id] ?? 'No department';
            $overtimeByDept[$name] = round(($overtimeByDept[$name] ?? 0) + $r->minutes / 60, 1);
        });

        $attendanceByDept = [];
        foreach ($ids as $emp) {
            if (! isset($assign[$date][$emp]) && ! isset($att[$date][$emp])) {
                continue;
            }
            $name = $dept[$emp] ?? 'No department';
            $attendanceByDept[$name] ??= ['department' => $name, 'present' => 0, 'absent' => 0];
            if ($this->isPresent($att[$date][$emp] ?? null)) {
                $attendanceByDept[$name]['present']++;
            } elseif (isset($assign[$date][$emp]) && ! isset($leave[$date][$emp])) {
                $attendanceByDept[$name]['absent']++;
            }
        }

        return [
            'active_leave_today' => ['count' => count($activeLeave), 'people' => $activeLeave],
            'leave_requests' => [
                'approved' => (int) ($leaveStatus['approved']->n ?? 0),
                'rejected' => (int) ($leaveStatus['rejected']->n ?? 0),
                'all' => (int) $leaveStatus->sum('n'),
                'approved_days' => round((float) ($leaveStatus['approved']->d ?? 0), 2),
            ],
            'paid_vs_unpaid_leave' => ['paid' => (float) ($paidVsUnpaid['paid'] ?? 0), 'unpaid' => (float) ($paidVsUnpaid['unpaid'] ?? 0)],
            'overtime' => [
                'pending' => (int) DB::table('hr_overtime_requests')->where('company_id', $companyId)->whereIn('employee_id', $ids)->where('status', 'pending')->count(),
                'approved_hours' => $this->overtimeHours($companyId, $ids, $start, $end),
            ],
            'overtime_trend' => $overtimeTrend,
            'overtime_by_department' => collect($overtimeByDept)->map(fn ($h, $name) => ['department' => $name, 'hours' => $h])->values()->all(),
            'attendance_completion' => [
                'records' => $records,
                'completed' => $completed,
                'percent' => $records > 0 ? round(100 * $completed / $records, 1) : null,
            ],
            'incomplete_attendance' => $incomplete,
            'attendance_by_department' => array_values($attendanceByDept),
            'absence_days' => array_sum(array_column($this->trendAbsences($start, $end, $assign, $att, $leave, $grace), 'absent')),
        ];
    }

    private function trendAbsences(CarbonImmutable $start, CarbonImmutable $end, array $assign, array $att, array $leave, int $grace): array
    {
        $out = [];
        for ($d = $start; $d->lte($end); $d = $d->addDay()) {
            $out[] = $this->dayCounts($d->toDateString(), $assign, $att, $leave, $grace);
        }

        return $out;
    }
}
