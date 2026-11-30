import { http } from '@/modules/core/api/http.ts'

export function show(id: number, returnAllTranslations = false) {
  return http.get(`/v1/menus/${id}`, {
    params: { return_all_translations: returnAllTranslations },
  })
}

export function update(id: number, item: Record<string, unknown>) {
  return http.put(`/v1/menus/${id}`, item)
}

export function store(item: Record<string, unknown>) {
  return http.post(`/v1/menus`, item)
}

export function toggleActive(id: number) {
  return http.patch(`/v1/menus/${id}/toggle-active`)
}

export function getFormMeta() {
  return http.get(`/v1/menus/form/meta`)
}
