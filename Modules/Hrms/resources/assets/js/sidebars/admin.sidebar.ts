import type { SidebarList } from '@/modules/core/contracts/SidebarItem.ts'

// HRMS has its own workspace (rail icon). Every item here belongs to workspace 'hr'.
export const adminSidebar: SidebarList = {
  target: 'admin',
  items: [
    { key: 'admin.hrms.dashboard', exact: true, workspace: 'hr', icon: 'tabler-layout-dashboard', label: 'Dashboard', to: { name: 'admin.hrms.dashboard' }, permission: 'admin.hrms_employees.index', sort: 1 },
    { key: 'admin.hrms.employees', exact: true, workspace: 'hr', icon: 'tabler-users', label: 'Employees', to: { name: 'admin.hrms.employees' }, permission: 'admin.hrms_employees.index', sort: 2 },
    { key: 'admin.hrms.designations', exact: true, workspace: 'hr', icon: 'tabler-id-badge-2', label: 'Designations', to: { name: 'admin.hrms.designations' }, permission: 'admin.hrms_employees.index', sort: 4 },
    { key: 'admin.hrms.roster', exact: true, workspace: 'hr', icon: 'tabler-clock', label: 'Shifts', to: { name: 'admin.hrms.roster' }, permission: 'admin.hrms_shifts.index', sort: 5 },
    { key: 'admin.hrms.document-types', exact: true, workspace: 'hr', icon: 'tabler-file-text', label: 'Document types', to: { name: 'admin.hrms.document-types' }, permission: 'admin.hrms_employees.index', sort: 6 },
    { key: 'admin.hrms.holidays', exact: true, workspace: 'hr', icon: 'tabler-calendar-event', label: 'Holidays', to: { name: 'admin.hrms.holidays' }, permission: 'admin.hrms_shifts.index', sort: 7 },
    { key: 'admin.hrms.branch-access', exact: true, workspace: 'hr', icon: 'tabler-shield-lock', label: 'Branch access', to: { name: 'admin.hrms.branch-access' }, permission: 'admin.hrms_employees.edit', sort: 8 },
    {
      key: 'admin.hrms.leave-group', workspace: 'hr', icon: 'tabler-calendar-check', label: 'Leave', permission: [], sort: 8,
      children: [
        { key: 'admin.hrms.leave', exact: true, label: 'Leave requests', to: { name: 'admin.hrms.leave' }, permission: 'admin.hrms_leave.index' },
        { key: 'admin.hrms.leave-approvals', exact: true, label: 'Leave approvals', to: { name: 'admin.hrms.leave-approvals' }, permission: 'admin.hrms_leave.approve' },
        { key: 'admin.hrms.leave-balances', exact: true, label: 'Leave balances', to: { name: 'admin.hrms.leave' }, permission: 'admin.hrms_leave.index' },
        { key: 'admin.hrms.leave-types', exact: true, label: 'Leave types', to: { name: 'admin.hrms.leave-types' }, permission: 'admin.hrms_leave.index' },
      ],
    },
    {
      key: 'admin.hrms.attendance-group', workspace: 'hr', icon: 'tabler-clipboard-check', label: 'Attendance', permission: [], sort: 9,
      children: [
        { key: 'admin.hrms.attendance', exact: true, label: 'Records', to: { name: 'admin.hrms.attendance' }, permission: 'admin.hrms_attendance.index' },
        { key: 'admin.hrms.attendance-overtime', exact: true, label: 'Overtime Requests', to: { name: 'admin.hrms.attendance-overtime' }, permission: 'admin.hrms_attendance.index' },
        { key: 'admin.hrms.attendance-events', exact: true, label: 'Events', to: { name: 'admin.hrms.attendance-events' }, permission: 'admin.hrms_attendance.index' },
        { key: 'admin.hrms.attendance-reports', exact: true, label: 'Reports', to: { name: 'admin.hrms.reports', query: { tab: 'attendance' } }, permission: 'admin.hrms_attendance.index' },
        { key: 'admin.hrms.attendance-policies', exact: true, label: 'Policies', to: { name: 'admin.hrms.attendance-policies' }, permission: 'admin.hrms_attendance.index' },
        { key: 'admin.hrms.attendance-geofences', exact: true, label: 'Geofences', to: { name: 'admin.hrms.attendance-geofences' }, permission: 'admin.hrms_attendance.index' },
        { key: 'admin.hrms.attendance-audit', exact: true, label: 'Audit Logs', to: { name: 'admin.hrms.attendance-audit' }, permission: 'admin.hrms_attendance.index' },
      ],
    },
    {
      key: 'admin.hrms.payroll-group', workspace: 'hr', icon: 'tabler-user-dollar', label: 'Payroll', permission: [], sort: 10,
      children: [
        { key: 'admin.hrms.payroll', exact: true, label: 'Payroll runs', to: { name: 'admin.hrms.payroll' }, permission: 'admin.hrms_payroll.index' },
        { key: 'admin.hrms.payroll-periods', exact: true, label: 'Payroll periods', to: { name: 'admin.hrms.payroll-periods' }, permission: 'admin.hrms_payroll.index' },
        { key: 'admin.hrms.payroll-salary', exact: true, label: 'Salary and advances', to: { name: 'admin.hrms.payroll' }, permission: 'admin.hrms_payroll.index' },
      ],
    },
    { key: 'admin.hrms.reports', exact: true, workspace: 'hr', icon: 'tabler-chart-bar', label: 'Reports', to: { name: 'admin.hrms.reports' }, permission: 'admin.hrms_leave.index', sort: 11 },
  ],
}
