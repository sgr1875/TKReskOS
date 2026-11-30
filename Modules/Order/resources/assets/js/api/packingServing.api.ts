import { http } from '@/modules/core/api/http.ts'

export function index() {
  return http.get('/v1/packing-serving')
}

export function update(productId: number, payload: { packing_charge: number; windows: string[] }) {
  return http.put(`/v1/packing-serving/${productId}`, payload)
}
