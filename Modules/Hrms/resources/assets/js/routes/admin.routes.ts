import type { RouteRecordRaw } from 'vue-router'

const adminRoutes: RouteRecordRaw[] = [
  {
    path: 'hrms',
    name: 'admin.hrms',
    meta: { title: 'HRMS', icon: 'tabler-users-group', workspace: 'hr' },
    children: [
      {
        path: 'dashboard',
        name: 'admin.hrms.dashboard',
        component: () => import('@/modules/hrms/pages/admin/dashboard/Index.vue'),
        meta: { title: 'Dashboard', permission: 'admin.hrms_employees.index' },
      },
      {
        path: 'employees',
        name: 'admin.hrms.employees',
        component: () => import('@/modules/hrms/pages/admin/employee/Index.vue'),
        meta: { title: 'Employees', permission: 'admin.hrms_employees.index' },
      },
      {
        path: 'employees/new',
        name: 'admin.hrms.employee-new',
        component: () => import('@/modules/hrms/pages/admin/employee/Form.vue'),
        meta: { title: 'New employee', permission: 'admin.hrms_employees.create' },
      },
      {
        path: 'employees/:id/edit',
        name: 'admin.hrms.employee-edit',
        component: () => import('@/modules/hrms/pages/admin/employee/Form.vue'),
        meta: { title: 'Edit employee', permission: 'admin.hrms_employees.edit' },
      },
      {
        path: 'employees/:id',
        name: 'admin.hrms.employee-show',
        component: () => import('@/modules/hrms/pages/admin/employee/Profile.vue'),
        meta: { title: 'Employee profile', permission: 'admin.hrms_employees.show' },
      },
      {
        path: 'departments',
        name: 'admin.hrms.departments',
        component: () => import('@/modules/hrms/pages/admin/master/Index.vue'),
        props: { resource: 'departments', title: 'Departments' },
        meta: { title: 'Departments', permission: 'admin.hrms_employees.index' },
      },
      {
        path: 'designations',
        name: 'admin.hrms.designations',
        component: () => import('@/modules/hrms/pages/admin/master/Index.vue'),
        props: { resource: 'designations', title: 'Designations' },
        meta: { title: 'Designations', permission: 'admin.hrms_employees.index' },
      },
      {
        path: 'shifts',
        name: 'admin.hrms.roster',
        component: () => import('@/modules/hrms/pages/admin/roster/Index.vue'),
        meta: { title: 'Shifts', permission: 'admin.hrms_shifts.index' },
      },
      {
        path: 'document-types',
        name: 'admin.hrms.document-types',
        component: () => import('@/modules/hrms/pages/admin/master/Index.vue'),
        props: { resource: 'document-types', title: 'Document types' },
        meta: { title: 'Document types', permission: 'admin.hrms_employees.index' },
      },
      {
        path: 'holidays',
        name: 'admin.hrms.holidays',
        component: () => import('@/modules/hrms/pages/admin/master/Index.vue'),
        props: { resource: 'holidays', title: 'Holidays' },
        meta: { title: 'Holidays', permission: 'admin.hrms_shifts.index' },
      },
      {
        path: 'leave',
        name: 'admin.hrms.leave',
        component: () => import('@/modules/hrms/pages/admin/leave/Index.vue'),
        meta: { title: 'Leave', permission: 'admin.hrms_leave.index' },
      },
      {
        path: 'attendance',
        name: 'admin.hrms.attendance',
        component: () => import('@/modules/hrms/pages/admin/attendance/Index.vue'),
        meta: { title: 'Attendance', permission: 'admin.hrms_attendance.index' },
      },
      {
        path: 'payroll',
        name: 'admin.hrms.payroll',
        component: () => import('@/modules/hrms/pages/admin/payroll/Index.vue'),
        meta: { title: 'Payroll', permission: 'admin.hrms_payroll.index' },
      },
      {
        path: 'payroll/periods',
        name: 'admin.hrms.payroll-periods',
        component: () => import('@/modules/hrms/pages/admin/payrollPeriods/Index.vue'),
        meta: { title: 'Payroll periods', permission: 'admin.hrms_payroll.index' },
      },
      {
        path: 'leave/approvals',
        name: 'admin.hrms.leave-approvals',
        component: () => import('@/modules/hrms/pages/admin/leaveApprovals/Index.vue'),
        meta: { title: 'Leave approvals', permission: 'admin.hrms_leave.approve' },
      },
      {
        path: 'leave/types',
        name: 'admin.hrms.leave-types',
        component: () => import('@/modules/hrms/pages/admin/leaveTypes/Index.vue'),
        meta: { title: 'Leave types', permission: 'admin.hrms_leave.index' },
      },
      {
        path: 'reports',
        name: 'admin.hrms.reports',
        component: () => import('@/modules/hrms/pages/admin/reports/Index.vue'),
        meta: { title: 'HR reports', permission: 'admin.hrms_leave.index' },
      },
      {
        path: 'attendance/overtime',
        name: 'admin.hrms.attendance-overtime',
        component: () => import('@/modules/hrms/pages/admin/attendance/overtime/Index.vue'),
        meta: { title: 'Overtime requests', permission: 'admin.hrms_attendance.index' },
      },
      {
        path: 'attendance/events',
        name: 'admin.hrms.attendance-events',
        component: () => import('@/modules/hrms/pages/admin/attendance/events/Index.vue'),
        meta: { title: 'Attendance events', permission: 'admin.hrms_attendance.index' },
      },
      {
        path: 'attendance/policy',
        name: 'admin.hrms.attendance-policies',
        component: () => import('@/modules/hrms/pages/admin/attendance/policies/Index.vue'),
        meta: { title: 'Attendance policy', permission: 'admin.hrms_attendance.index' },
      },
      {
        path: 'attendance/geofences',
        name: 'admin.hrms.attendance-geofences',
        component: () => import('@/modules/hrms/pages/admin/attendance/geofences/Index.vue'),
        meta: { title: 'Geofences', permission: 'admin.hrms_attendance.index' },
      },
      {
        path: 'attendance/geofences/new',
        name: 'admin.hrms.geofence-new',
        component: () => import('@/modules/hrms/pages/admin/attendance/geofences/Form.vue'),
        meta: { title: 'New geofence', permission: 'admin.hrms_attendance.edit' },
      },
      {
        path: 'attendance/geofences/:id/edit',
        name: 'admin.hrms.geofence-edit',
        component: () => import('@/modules/hrms/pages/admin/attendance/geofences/Form.vue'),
        meta: { title: 'Edit geofence', permission: 'admin.hrms_attendance.edit' },
      },
      {
        path: 'access',
        name: 'admin.hrms.branch-access',
        component: () => import('@/modules/hrms/pages/admin/access/Index.vue'),
        meta: { title: 'Branch access', permission: 'admin.hrms_employees.edit' },
      },
      {
        path: 'attendance/audit',
        name: 'admin.hrms.attendance-audit',
        component: () => import('@/modules/hrms/pages/admin/attendance/audit/Index.vue'),
        meta: { title: 'Audit logs', permission: 'admin.hrms_attendance.index' },
      },
    ],
  },
]

export default adminRoutes
