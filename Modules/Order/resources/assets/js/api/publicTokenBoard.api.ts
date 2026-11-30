import { http } from '@/modules/core/api/http.ts'

export type PublicToken = {
  token: string
  status: 'preparing' | 'ready'
  is_vip: boolean
}

export type PublicTokenBoard = {
  branch_name: string
  tokens: PublicToken[]
}

// No login: the board shows token numbers only.
export const publicTokenBoard = (branchId: number | string) =>
  http.get<{ body: PublicTokenBoard }>(`/v1/public/tokens/${encodeURIComponent(String(branchId))}`)
