import { http } from '@/modules/core/api/http.ts'

export type WebsiteOrderDelivery = {
  id: number
  status: string
  driver: string | null
  accepted_by: 'driver' | 'staff' | null
  offered_to: number
  offers_open: number
}

export type WebsiteOrderRow = {
  id: number
  branch_id: number
  reference_no: string
  type: string
  status: string
  payment_status: string
  total: number
  items: number
  phone: string
  created_at: string
  delivery: WebsiteOrderDelivery | null
}

// Today's website orders for the signed-in user's branch.
export function listWebsiteOrders() {
  return http.get('/v1/website-orders')
}

// Each action below also sends the customer a WhatsApp message on the branch's number.
export function acceptWebsiteOrder(id: number) {
  return http.post(`/v1/website-orders/${id}/accept`)
}

export function confirmWebsiteOrderPayment(id: number) {
  return http.post(`/v1/website-orders/${id}/confirm-payment`)
}

export function cancelWebsiteOrder(id: number) {
  return http.post(`/v1/website-orders/${id}/cancel`)
}
