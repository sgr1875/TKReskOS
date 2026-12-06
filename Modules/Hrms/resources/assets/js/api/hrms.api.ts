import { http } from '@/modules/core/api/http.ts'

export const employees = () => http.get('/v1/hrms/employees')
export const saveEmployee = (id: number | null, payload: Record<string, unknown>) =>
  id ? http.put(`/v1/hrms/employees/${id}`, payload) : http.post('/v1/hrms/employees', payload)

export const shiftTemplates = () => http.get('/v1/hrms/shift-templates')
export const saveShiftTemplate = (id: number | null, payload: Record<string, unknown>) =>
  id ? http.put(`/v1/hrms/shift-templates/${id}`, payload) : http.post('/v1/hrms/shift-templates', payload)
export const assignShift = (payload: { employee_id: number; shift_template_id: number | null; from: string; to: string }) =>
  http.post('/v1/hrms/roster/assign', payload)
export const roster = (from: string, to: string) => http.get('/v1/hrms/roster', { params: { from, to } })

export const clock = (employeeId: number, direction: 'in' | 'out', at?: { latitude: number; longitude: number } | null) =>
  http.post('/v1/hrms/attendance/clock', { employee_id: employeeId, direction, ...(at ?? {}) })
export const recordAttendance = (payload: Record<string, unknown>) => http.post('/v1/hrms/attendance', payload)

export const leaveTypes = () => http.get('/v1/hrms/leave-types')
export const saveLeaveType = (id: number | null, payload: Record<string, unknown>) =>
  id ? http.put(`/v1/hrms/leave-types/${id}`, payload) : http.post('/v1/hrms/leave-types', payload)
export const leaveRequests = () => http.get('/v1/hrms/leave-requests')
export const leaveBalances = (year: number) => http.get('/v1/hrms/leave-balances', { params: { year } })
export const requestLeave = (payload: Record<string, unknown>) => http.post('/v1/hrms/leave-requests', payload)
export const decideLeave = (id: number, decision: 'approve' | 'reject') =>
  http.post(`/v1/hrms/leave-requests/${id}/decide`, { decision })
export const cancelLeave = (id: number) => http.post(`/v1/hrms/leave-requests/${id}/cancel`)

export const salaries = (employeeId: number) => http.get(`/v1/hrms/payroll/employees/${employeeId}/salary`)
export const addSalary = (employeeId: number, payload: Record<string, unknown>) =>
  http.post(`/v1/hrms/payroll/employees/${employeeId}/salary`, payload)
export const advances = () => http.get('/v1/hrms/payroll/advances')
export const giveAdvance = (payload: Record<string, unknown>) => http.post('/v1/hrms/payroll/advances', payload)
export const payrollRuns = () => http.get('/v1/hrms/payroll/runs')
export const calculateRun = (month: string) => http.post('/v1/hrms/payroll/runs', { month })
export const payslips = (runId: number) => http.get(`/v1/hrms/payroll/runs/${runId}/payslips`)
export const payslipPdf = (payslipId: number) =>
  http.get(`/v1/hrms/payroll/payslips/${payslipId}/pdf`, { responseType: 'blob' })
export const finalizeRun = (runId: number) => http.post(`/v1/hrms/payroll/runs/${runId}/finalize`)

export const dashboard = () => http.get('/v1/hrms/dashboard')
export const masters = (resource: string) => http.get(`/v1/hrms/masters/${resource}`)
export const saveMaster = (resource: string, id: number | null, payload: Record<string, unknown>) =>
  id ? http.put(`/v1/hrms/masters/${resource}/${id}`, payload) : http.post(`/v1/hrms/masters/${resource}`, payload)
export const deleteMaster = (resource: string, id: number) => http.delete(`/v1/hrms/masters/${resource}/${id}`)

export const employeeFormMeta = (params?: Record<string, unknown>) => http.get('/v1/hrms/employees/form-meta', { params })
export const employeeProfile = (id: number) => http.get(`/v1/hrms/employees/${id}/profile`)
export const employeeShifts = (id: number) => http.get(`/v1/hrms/employees/${id}/shifts`)
export const saveEmployeeShifts = (id: number, rows: Record<string, unknown>[]) =>
  http.put(`/v1/hrms/employees/${id}/shifts`, { rows })

export const leaveReport = (from: string, to: string) => http.get('/v1/hrms/reports/leave', { params: { from, to } })
export const attendanceReport = (month: string) => http.get('/v1/hrms/reports/attendance', { params: { month } })

export const attendanceEvents = (params: { from?: string; to?: string; employee_id?: number | null }) =>
  http.get('/v1/hrms/attendance/events', { params })
export const overtimeRequestsList = (from: string, to: string) => http.get('/v1/hrms/attendance/overtime', { params: { from, to } })
export const requestOvertime = (payload: Record<string, unknown>) => http.post('/v1/hrms/attendance/overtime', payload)
export const decideOvertime = (id: number, decision: 'approve' | 'reject') =>
  http.post(`/v1/hrms/attendance/overtime/${id}/decide`, { decision })
export const attendancePolicy = () => http.get('/v1/hrms/attendance/policy')
export const saveAttendancePolicy = (grace_minutes: number) => http.put('/v1/hrms/attendance/policy', { grace_minutes })
export const geofences = () => http.get('/v1/hrms/geofences')
export const saveGeofence = (id: number | null, payload: Record<string, unknown>) =>
  id ? http.put(`/v1/hrms/geofences/${id}`, payload) : http.post('/v1/hrms/geofences', payload)
export const auditLogs = (limit = 200) => http.get('/v1/hrms/audit-logs', { params: { limit } })

export const branches = () => http.get('/v1/hrms/geofences/branches')

export const accessUsers = () => http.get('/v1/hrms/access/users')
export const saveAccess = (userId: number, branchIds: number[]) => http.put(`/v1/hrms/access/users/${userId}`, { branch_ids: branchIds })

export const ifscLookup = (code: string) => http.get(`/v1/hrms/ifsc/${encodeURIComponent(code)}`)

export const workforceInsights = (params: { date?: string; from?: string; to?: string }) =>
  http.get('/v1/hrms/dashboard/insights', { params })
