import { http } from '@/modules/core/api/http.ts'
import { cachedGet } from '@/modules/pos/services/viewerCache.ts'

interface PosProductFilters {
  search?: string
  category_ids?: Array<number | string>
  page?: number
  per_page?: number
}

interface PosCustomerFilters {
  branch_id?: number | null
  search?: string
  page?: number
  per_page?: number
}

export function getConfiguration(branchId?: number) {
  return cachedGet(`/v1/pos/viewer/configuration`, { branch_id: branchId })
}

export function getMenuItems(menuId: number) {
  return http.get(`/v1/pos/viewer/menu-items/${menuId}`)
}

export function getMenuCategories(menuId: number) {
  return cachedGet(`/v1/pos/viewer/menu-items/${menuId}/categories`)
}

export function getProducts(menuId: number, filters: PosProductFilters = {}) {
  return cachedGet(`/v1/pos/viewer/menu-items/${menuId}/products`, { ...filters })
}

export function getCustomers(filters: PosCustomerFilters = {}) {
  return cachedGet(`/v1/pos/viewer/customers`, { ...filters })
}
