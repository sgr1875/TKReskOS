import { http } from '@/modules/core/api/http.ts'

export interface StaffAssistantFacts {
  as_of: string
  low_stock: { count: number; items: { name: string; current_stock: string; alert_quantity: string }[] }
  sales_today: { orders: number; total: string }
  open_indents: { count: number }
}

export interface StaffAssistantResponse {
  facts: StaffAssistantFacts
  answer: string | null
  error: string | null
}

export function askStaffAssistant(question: string) {
  return http.post<{ body: StaffAssistantResponse }>('/staff-assistant/ask', { question })
}

export interface ChatMessage {
  role: 'user' | 'assistant'
  content: string
}

export function sendAssistantChat(messages: ChatMessage[]) {
  return http.post<{ body: { reply: string } }>('/assistant/chat', { messages })
}
