import { http } from '@/modules/core/api/http.ts'
import { indentBranchId } from '@/modules/indent/composables/indentBranch.ts'

// Every Indent request carries the chosen branch so unassigned users reach their own data.
const branch = (extra: Record<string, unknown> = {}) => ({
  ...extra,
  ...(indentBranchId.value ? { branch_id: indentBranchId.value } : {}),
})

export const indents = (params: Record<string, unknown> = {}) => http.get('/v1/indents', { params: branch(params) })
export const indent = (id: number) => http.get(`/v1/indents/${id}`)
export const indentReport = (params: Record<string, unknown> = {}) => http.get('/v1/indents/report', { params: branch(params) })
export const indentReportDay = (params: Record<string, unknown>) => http.get('/v1/indents/report/day', { params: branch(params) })
export const indentReportDayExport = (params: Record<string, unknown>) =>
  http.get('/v1/indents/report/day/export', { params: branch(params), responseType: 'blob' })
export const indentMeta = () => http.get('/v1/indents/form/meta', { params: branch() })
export const saveIndent = (id: number | null, payload: Record<string, unknown>) =>
  id ? http.put(`/v1/indents/${id}`, branch(payload)) : http.post('/v1/indents', branch(payload))
export const submitIndent = (id: number) => http.post(`/v1/indents/${id}/submit`)
export const withdrawIndent = (id: number) => http.post(`/v1/indents/${id}/withdraw`)
export const decideIndent = (id: number, payload: Record<string, unknown>) => http.post(`/v1/indents/${id}/decision`, payload)

export const indentMasters = (type: string) => http.get(`/v1/indent-masters/${type}`, { params: branch() })
export const saveIndentMaster = (type: string, id: number | null, payload: Record<string, unknown>) =>
  id ? http.put(`/v1/indent-masters/${type}/${id}`, branch(payload)) : http.post(`/v1/indent-masters/${type}`, branch(payload))
export const deleteIndentMaster = (type: string, id: number) => http.delete(`/v1/indent-masters/${type}/${id}`)

export const indentTemplates = (departmentId?: number | null) =>
  http.get('/v1/indent-templates', { params: branch(departmentId ? { department_id: departmentId } : {}) })
export const indentTemplate = (id: number) => http.get(`/v1/indent-templates/${id}`)
export const saveIndentTemplate = (id: number | null, payload: Record<string, unknown>) =>
  id ? http.put(`/v1/indent-templates/${id}`, branch(payload)) : http.post('/v1/indent-templates', branch(payload))
export const deleteIndentTemplate = (id: number) => http.delete(`/v1/indent-templates/${id}`)

export const storeQueue = () => http.get('/v1/indent-store/queue', { params: branch() })
export const storeShortages = () => http.get('/v1/indent-store/shortages', { params: branch() })
export const issueIndent = (id: number, lines: { item_id: number; quantity: string }[]) =>
  http.post(`/v1/indents/${id}/issue`, { lines })
export const closeShortIndent = (id: number) => http.post(`/v1/indents/${id}/close-short`)
export const receiveIndent = (id: number, lines: { item_id: number; quantity: string }[]) =>
  http.post(`/v1/indents/${id}/receive`, { lines })
export const returnIndent = (id: number, lines: { item_id: number; quantity: string }[]) =>
  http.post(`/v1/indents/${id}/return`, { lines })

export const indentDepartmentMembers = () => http.get('/v1/indent-masters/department-members', { params: branch() })
export const attachDepartmentMember = (payload: { department_id: number, user_id: number, role: string }) =>
  http.post('/v1/indent-masters/department-members', branch(payload))
export const detachDepartmentMember = (id: number) => http.delete(`/v1/indent-masters/department-members/${id}`, { params: branch() })
