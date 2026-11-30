import { http } from '@/modules/core/api/http.ts'

export function index() {
  return http.get('/v1/recipes')
}

export function meta() {
  return http.get('/v1/recipes/form/meta')
}

export function store(payload: { kind: 'dish' | 'prep'; name: string }) {
  return http.post('/v1/recipes', payload)
}

export function show(id: number) {
  return http.get(`/v1/recipes/${id}`)
}

export function update(id: number, payload: Record<string, unknown>) {
  return http.put(`/v1/recipes/${id}`, payload)
}

export function publish(id: number) {
  return http.post(`/v1/recipes/${id}/publish`)
}

export function newVersion(id: number) {
  return http.post(`/v1/recipes/${id}/new-version`)
}

export function setIngredientAttributes(ingredientId: number, payload: Record<string, unknown>) {
  return http.put(`/v1/recipes/ingredients/${ingredientId}/attributes`, payload)
}

export function destroy(id: number) {
  return http.delete(`/v1/recipes/${id}`)
}

export function retire(id: number) {
  return http.post(`/v1/recipes/${id}/retire`)
}

export function convertImage(mediaId: number) {
  return http.post('/v1/recipes/image-to-lines', { media_id: mediaId })
}

export function uploadImage(file: File) {
  const form = new FormData()
  form.append('file', file)

  return http.post('/v1/media', form)
}
