import { http } from '@/modules/core/api/http.ts'

export type PublicOrderItem = {
  name: string
  quantity: number
  status: 'pending' | 'preparing' | 'ready' | 'served' | 'cancelled' | 'refunded' | string
}

export type PublicOrderStatus = {
  reference_no: string
  type: string
  status: string
  payment_status: string
  branch_name: string | null
  placed_at: string
  updated_at: string
  items: PublicOrderItem[]
}

// No login: the random token in the customer's link is the only key.
export const publicOrderStatus = (token: string) =>
  http.get<{ body: PublicOrderStatus }>(`/v1/public/orders/${encodeURIComponent(token)}/status`)
