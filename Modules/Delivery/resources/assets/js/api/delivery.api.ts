import { http } from '@/modules/core/api/http.ts'

// Paths are relative to the API base (/api), so '/v1/...' is /api/v1/...

function list(body: any): any[] {
  if (Array.isArray(body)) return body
  return Array.isArray(body?.data) ? body.data : []
}

export async function getFirstBranchId(): Promise<number> {
  const res = await http.get('/v1/branches')
  return Number(list(res.data.body)[0]?.id ?? 0)
}

export async function listDeliveries(branchId: number, date: string) {
  const res = await http.get('/v1/deliveries', { params: { branch_id: branchId, date } })
  return list(res.data.body)
}

export async function listRiders(branchId: number) {
  const res = await http.get('/v1/delivery-riders', { params: { branch_id: branchId } })
  return list(res.data.body)
}

export async function createRider(payload: FormData | Record<string, unknown>) {
  return (await http.post('/v1/delivery-riders', payload)).data
}

export async function deleteRider(id: number) {
  return (await http.delete(`/v1/delivery-riders/${id}`)).data
}

export async function sendRiderStats(id: number) {
  return (await http.post(`/v1/delivery-riders/${id}/send-stats`)).data
}

export async function getIncentiveRules(branchId: number) {
  return (await http.get('/v1/delivery-incentives', { params: { branch_id: branchId } })).data.body
}

export async function saveIncentiveRules(payload: Record<string, unknown>) {
  return (await http.put('/v1/delivery-incentives', payload)).data
}

export async function getMessageTemplates() {
  return (await http.get('/v1/delivery-message-templates')).data.body
}

export async function saveMessageTemplate(key: string, body: string) {
  return (await http.put(`/v1/delivery-message-templates/${key}`, { body })).data
}

export async function resetMessageTemplate(key: string) {
  return (await http.delete(`/v1/delivery-message-templates/${key}`)).data
}

export async function previewMessageTemplate(key: string, body: string) {
  return (await http.post(`/v1/delivery-message-templates/${key}/preview`, { body })).data.body
}

export async function updateRider(id: number, payload: Record<string, unknown>) {
  return (await http.patch(`/v1/delivery-riders/${id}`, payload)).data
}

export async function approveRider(id: number) {
  return (await http.post(`/v1/delivery-riders/${id}/approve`)).data
}

export async function rejectRider(id: number, reason: string) {
  return (await http.post(`/v1/delivery-riders/${id}/reject`, { reason })).data
}

/** Identity images are private, so they are fetched with the staff token and opened as a blob. */
export async function fetchRiderDocument(id: number, type: 'aadhaar' | 'pan' | 'license'): Promise<Blob> {
  const res = await http.get(`/v1/delivery-riders/${id}/documents/${type}`, { responseType: 'blob' })

  return res.data
}

export async function assignDelivery(id: number, riderId: number) {
  return (await http.post(`/v1/deliveries/${id}/assign`, { rider_id: riderId })).data
}

export async function setDeliveryStatus(id: number, payload: Record<string, unknown>) {
  return (await http.post(`/v1/deliveries/${id}/status`, payload)).data
}

export async function getDeliverySettings(branchId: number) {
  return (await http.get('/v1/delivery-settings', { params: { branch_id: branchId } })).data.body
}

export async function saveDeliverySettings(payload: Record<string, unknown>) {
  return (await http.put('/v1/delivery-settings', payload)).data
}

export async function getDeliveryDashboard(branchId: number, date: string) {
  return (await http.get('/v1/delivery-ops/dashboard', { params: { branch_id: branchId, date } })).data.body
}

export async function getDeliveryTracking(branchId: number) {
  return (await http.get('/v1/delivery-ops/tracking', { params: { branch_id: branchId } })).data.body
}

export async function searchDeliveries(branchId: number, params: Record<string, unknown>) {
  const res = await http.get('/v1/deliveries', { params: { branch_id: branchId, ...params } })
  return list(res.data.body)
}

export async function getDelivery(id: number) {
  return (await http.get(`/v1/deliveries/${id}`)).data.body
}

export async function pauseDelivery(id: number, note?: string) {
  return (await http.post(`/v1/deliveries/${id}/pause`, { note })).data
}

export async function resumeDelivery(id: number) {
  return (await http.post(`/v1/deliveries/${id}/resume`)).data
}

export async function retryDelivery(id: number) {
  return (await http.post(`/v1/deliveries/${id}/retry`)).data
}

export async function getFinancialSummary(branchId: number, from?: string, to?: string) {
  const res = await http.get('/v1/delivery-financials/summary', { params: { branch_id: branchId, from, to } })
  return list(res.data.body)
}

export async function getRiderLedger(riderId: number) {
  return (await http.get(`/v1/delivery-financials/riders/${riderId}`)).data.body
}

export async function recordCodHandover(riderId: number, amount: number, notes?: string) {
  return (await http.post('/v1/delivery-financials/cod-handovers', { rider_id: riderId, amount, notes })).data
}

export async function voidDriverEarning(id: number, reason: string) {
  return (await http.post(`/v1/delivery-financials/earnings/${id}/void`, { reason })).data
}

export async function createDriverPayout(payload: Record<string, unknown>) {
  return (await http.post('/v1/delivery-financials/payouts', payload)).data
}

export async function listPayoutIssues(branchId: number, status?: string) {
  const res = await http.get('/v1/delivery-financials/issues', { params: { branch_id: branchId, status } })
  return list(res.data.body)
}

export async function raisePayoutIssue(riderId: number, message: string, earningId?: number | null) {
  return (await http.post('/v1/delivery-financials/issues', { rider_id: riderId, message, earning_id: earningId || null })).data
}

export async function resolvePayoutIssue(id: number, resolution: string) {
  return (await http.post(`/v1/delivery-financials/issues/${id}/resolve`, { resolution })).data
}

export async function getFinancialAnalytics(branchId: number, from: string, to: string) {
  return (await http.get('/v1/delivery-financials/analytics', { params: { branch_id: branchId, from, to } })).data.body
}

export async function listZones(branchId: number) {
  const res = await http.get('/v1/delivery-pricing/zones', { params: { branch_id: branchId } })
  return list(res.data.body)
}

export async function saveZone(id: number | null, payload: Record<string, unknown>) {
  return id
    ? (await http.put(`/v1/delivery-pricing/zones/${id}`, payload)).data
    : (await http.post('/v1/delivery-pricing/zones', payload)).data
}

export async function deleteZone(id: number) {
  return (await http.delete(`/v1/delivery-pricing/zones/${id}`)).data
}

export async function listSurcharges(branchId: number) {
  const res = await http.get('/v1/delivery-pricing/surcharges', { params: { branch_id: branchId } })
  return list(res.data.body)
}

export async function saveSurcharge(id: number | null, payload: Record<string, unknown>) {
  return id
    ? (await http.put(`/v1/delivery-pricing/surcharges/${id}`, payload)).data
    : (await http.post('/v1/delivery-pricing/surcharges', payload)).data
}

export async function deleteSurcharge(id: number) {
  return (await http.delete(`/v1/delivery-pricing/surcharges/${id}`)).data
}
