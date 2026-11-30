import { http } from '@/modules/core/api/http.ts'

export type WhatsAppOrderRow = {
  id: number
  reference_no: string
  status: string
  total: number
  items: number
  phone: string
  created_at: string
  payment_status: 'awaiting' | 'reference_received' | 'paid' | null
  payment_reference: string | null
}

export function getWhatsAppPaymentSettings() {
  return http.get('/v1/whatsapp-orders/payment-settings')
}

export function saveWhatsAppPaymentSettings(releaseOnPayment: boolean) {
  return http.put('/v1/whatsapp-orders/payment-settings', { release_on_payment: releaseOnPayment })
}

// Manager confirms the payment after checking the bank or UPI app.
export function confirmWhatsAppPayment(orderId: number) {
  return http.post(`/v1/whatsapp-orders/${orderId}/confirm-payment`)
}

// Staff cancel an unpaid WhatsApp order; the customer is told on WhatsApp.
export function cancelWhatsAppOrder(orderId: number) {
  return http.post(`/v1/whatsapp-orders/${orderId}/cancel`)
}

export function getWhatsAppMenuTheme() {
  return http.get('/v1/whatsapp-orders/menu-theme')
}

export function saveWhatsAppMenuTheme(colours: Record<string, string>) {
  return http.put('/v1/whatsapp-orders/menu-theme', { colours })
}

// Today's WhatsApp orders for the signed-in user's branch.
export function listWhatsAppOrders() {
  return http.get('/v1/whatsapp-orders')
}

// Accepting moves the held order to Confirmed, which sends it to the kitchen (same call as the order screen).
export function acceptWhatsAppOrder(id: number) {
  return http.patch(`/v1/orders/${id}/move-to-next-status`)
}

export type WhatsAppTemplate = {
  key: string
  label: string
  hint: string
  default: string
  body: string
  customised: boolean
}

export function getWhatsAppTemplates(branchId?: number | null) {
  return http.get('/v1/whatsapp-orders/templates', { params: branchId ? { branch_id: branchId } : {} })
}

// An empty body removes the override, so the default text is used again.
export function saveWhatsAppTemplates(templates: { key: string; body: string }[], branchId?: number | null) {
  return http.put('/v1/whatsapp-orders/templates', { templates, branch_id: branchId ?? null })
}

