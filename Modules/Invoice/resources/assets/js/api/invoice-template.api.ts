import { http } from '@/modules/core/api/http.ts'

export type InvoicePaperSize = 'A4' | '58mm' | '80mm'

// A4 blocks carry a position and size in mm. Thermal blocks carry only key, visible and font; their order is the print order.
// Custom text blocks (custom_1 .. custom_8) also carry a title and a body.
export interface InvoiceTemplateBlock {
  key: string
  visible: boolean
  x?: number
  y?: number
  w?: number
  h?: number
  font: number
  title?: string
  body?: string
}

export interface InvoiceTemplateSummary {
  id: number
  name: string
  paper_size: InvoicePaperSize
  is_thermal: boolean
  is_default: boolean
  updated_at: string | null
}

export interface InvoiceTemplateDetail extends InvoiceTemplateSummary {
  layout: { blocks: InvoiceTemplateBlock[] }
  default_layout: { blocks: InvoiceTemplateBlock[] }
  block_keys: string[]
}

export function listTemplates(paper?: InvoicePaperSize) {
  return http.get('/v1/invoice-templates', { params: paper ? { paper_size: paper } : {} })
}

export function showTemplate(id: number | string) {
  return http.get(`/v1/invoice-templates/${id}`)
}

export function createTemplate(name: string, paperSize: InvoicePaperSize) {
  return http.post('/v1/invoice-templates', { name, paper_size: paperSize })
}

export function updateTemplate(
  id: number | string,
  payload: { name: string; paper_size: InvoicePaperSize; layout: { blocks: InvoiceTemplateBlock[] } },
) {
  return http.put(`/v1/invoice-templates/${id}`, payload)
}

export function duplicateTemplate(id: number | string) {
  return http.post(`/v1/invoice-templates/${id}/duplicate`)
}

export function setDefaultTemplate(id: number | string) {
  return http.post(`/v1/invoice-templates/${id}/default`)
}

export function deleteTemplate(id: number | string) {
  return http.delete(`/v1/invoice-templates/${id}`)
}

export function previewTemplate(id: number | string) {
  return http.get(`/v1/invoice-templates/${id}/preview`, { responseType: 'blob' })
}
