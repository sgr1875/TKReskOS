<?php

use Illuminate\Support\Facades\Route;
use Modules\Hrms\Http\Controllers\Api\V1\DesignationImportController;
use Modules\Hrms\Http\Controllers\Api\V1\EmployeeImportController;
use Modules\Hrms\Http\Controllers\Api\V1\PayrollController;
use Modules\Hrms\Http\Controllers\Api\V1\WorkforceController;

Route::controller(WorkforceController::class)->prefix('hrms')->group(function () {
    Route::get('dashboard', 'dashboard')->middleware('can:admin.hrms_employees.index');
    Route::get('dashboard/insights', 'insights')->middleware('can:admin.hrms_employees.index');
    Route::get('ifsc/{code}', 'ifscLookup')->middleware('can:admin.hrms_employees.index');
    Route::get('employees/form-meta', 'employeeFormMeta')->middleware('can:admin.hrms_employees.index');
    Route::get('employees/{id}/profile', 'employeeProfile')->whereNumber('id')->middleware('can:admin.hrms_employees.show');
    Route::get('employees/{id}/shifts', 'employeeShifts')->whereNumber('id')->middleware('can:admin.hrms_employees.index');
    Route::put('employees/{id}/shifts', 'saveEmployeeShifts')->whereNumber('id')->middleware('can:admin.hrms_employees.edit');
    Route::get('employees', 'employees')->middleware('can:admin.hrms_employees.index');
    Route::post('employees', 'saveEmployee')->middleware('can:admin.hrms_employees.create');
    Route::put('employees/{id}', 'saveEmployee')->whereNumber('id')->middleware('can:admin.hrms_employees.edit');

    Route::get('shift-templates', 'shiftTemplates')->middleware('can:admin.hrms_shifts.index');
    Route::post('shift-templates', 'saveShiftTemplate')->middleware('can:admin.hrms_shifts.create');
    Route::put('shift-templates/{id}', 'saveShiftTemplate')->whereNumber('id')->middleware('can:admin.hrms_shifts.edit');
    Route::post('roster/assign', 'assignShift')->middleware('can:admin.hrms_shifts.edit');
    Route::get('roster', 'roster')->middleware('can:admin.hrms_shifts.index');

    Route::post('attendance/clock', 'clock')->middleware('can:admin.hrms_attendance.create');
    Route::post('attendance', 'recordAttendance')->middleware('can:admin.hrms_attendance.edit');

    Route::get('leave-types', 'leaveTypes')->middleware('can:admin.hrms_leave.index');
    Route::post('leave-types', 'saveLeaveType')->middleware('can:admin.hrms_leave.edit');
    Route::put('leave-types/{id}', 'saveLeaveType')->whereNumber('id')->middleware('can:admin.hrms_leave.edit');
    Route::get('leave-balances', 'leaveBalances')->middleware('can:admin.hrms_leave.index');
    Route::get('reports/leave', 'leaveReport')->middleware('can:admin.hrms_leave.index');
    Route::get('reports/attendance', 'attendanceReport')->middleware('can:admin.hrms_attendance.index');
    Route::get('leave-requests', 'leaveRequests')->middleware('can:admin.hrms_leave.index');
    Route::post('leave-requests', 'requestLeave')->middleware('can:admin.hrms_leave.create');
    Route::post('leave-requests/{id}/decide', 'decideLeave')->whereNumber('id')->middleware('can:admin.hrms_leave.approve');
    Route::post('leave-requests/{id}/cancel', 'cancelLeave')->whereNumber('id')->middleware('can:admin.hrms_leave.create');
});

Route::controller(\Modules\Hrms\Http\Controllers\Api\V1\AttendanceController::class)->prefix('hrms')->group(function () {
    Route::get('attendance/events', 'events')->middleware('can:admin.hrms_attendance.index');
    Route::get('attendance/overtime', 'overtimeRequests')->middleware('can:admin.hrms_attendance.index');
    Route::post('attendance/overtime', 'requestOvertime')->middleware('can:admin.hrms_attendance.create');
    Route::post('attendance/overtime/{id}/decide', 'decideOvertime')->whereNumber('id')->middleware('can:admin.hrms_attendance.edit');
    Route::get('attendance/policy', 'attendancePolicy')->middleware('can:admin.hrms_attendance.index');
    Route::put('attendance/policy', 'saveAttendancePolicy')->middleware('can:admin.hrms_attendance.edit');
    Route::get('geofences', 'geofences')->middleware('can:admin.hrms_attendance.index');
    Route::get('geofences/branches', 'branches')->middleware('can:admin.hrms_attendance.index');
    Route::post('geofences', 'saveGeofence')->middleware('can:admin.hrms_attendance.edit');
    Route::put('geofences/{id}', 'saveGeofence')->whereNumber('id')->middleware('can:admin.hrms_attendance.edit');
    Route::get('audit-logs', 'auditLogs')->middleware('can:admin.hrms_attendance.index');
});

Route::controller(\Modules\Hrms\Http\Controllers\Api\V1\BranchAccessController::class)->prefix('hrms')->group(function () {
    Route::get('access/users', 'users')->middleware('can:admin.hrms_employees.index');
    Route::put('access/users/{id}', 'update')->whereNumber('id')->middleware('can:admin.hrms_employees.edit');
});

Route::controller(\Modules\Hrms\Http\Controllers\Api\V1\MasterController::class)->prefix('hrms/masters/{resource}')
    ->where(['resource' => 'departments|designations|document-types|holidays'])->group(function () {
        Route::get('/', 'index')->middleware('can:admin.hrms_employees.index');
        Route::post('/', 'store')->middleware('can:admin.hrms_employees.create');
        Route::put('/{id}', 'update')->whereNumber('id')->middleware('can:admin.hrms_employees.edit');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->middleware('can:admin.hrms_employees.edit');
    });

Route::controller(DesignationImportController::class)->prefix('hrms/designations')->group(function () {
    Route::get('import-template', 'template')->middleware('can:admin.hrms_employees.create');
    Route::post('import-preview', 'preview')->middleware('can:admin.hrms_employees.create');
    Route::post('import', 'store')->middleware('can:admin.hrms_employees.create');
});

Route::controller(EmployeeImportController::class)->prefix('hrms/employees')->group(function () {
    Route::get('import-template', 'template')->middleware('can:admin.hrms_employees.create');
    Route::post('import-preview', 'preview')->middleware('can:admin.hrms_employees.create');
    Route::post('import', 'store')->middleware('can:admin.hrms_employees.create');
});

Route::controller(PayrollController::class)->prefix('hrms/payroll')->group(function () {
    Route::get('employees/{employeeId}/salary', 'salaries')->whereNumber('employeeId')->middleware('can:admin.hrms_payroll.show');
    Route::post('employees/{employeeId}/salary', 'addSalary')->whereNumber('employeeId')->middleware('can:admin.hrms_payroll.edit');
    Route::get('advances', 'advances')->middleware('can:admin.hrms_payroll.index');
    Route::post('advances', 'giveAdvance')->middleware('can:admin.hrms_payroll.create');
    Route::get('runs', 'runs')->middleware('can:admin.hrms_payroll.index');
    Route::post('runs', 'calculate')->middleware('can:admin.hrms_payroll.create');
    Route::get('runs/{runId}/payslips', 'payslips')->whereNumber('runId')->middleware('can:admin.hrms_payroll.show');
    Route::get('payslips/{id}/pdf', 'payslipPdf')->whereNumber('id')->middleware('can:admin.hrms_payroll.show');
    Route::post('runs/{runId}/finalize', 'finalize')->whereNumber('runId')->middleware('can:admin.hrms_payroll.approve');
});
