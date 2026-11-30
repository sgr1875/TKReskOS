import { http } from '@/modules/core/api/http.ts'

export type EvolutionSettings = {
  enabled: boolean
  provider: 'evolution' | 'meta_cloud'
  base_url: string
  public_base_url: string
  instance_name: string
  api_key_set: boolean
  phone_number_id: string
  access_token_set: boolean
  template_name: string
  payment_template_name: string
  template_language: string
  api_version: string
}

export type EvolutionBranch = { id: number; name: string; instance_name: string | null }

export type EvolutionOverview = { settings: EvolutionSettings; branches: EvolutionBranch[] }

export const evolutionOverview = () => http.get<{ body: EvolutionOverview }>('/v1/evolution')

export const saveEvolutionSettings = (payload: Partial<EvolutionSettings> & { api_key?: string; access_token?: string }) =>
  http.put<{ body: EvolutionOverview }>('/v1/evolution/settings', payload)

export const createEvolutionInstance = (branchId: number) =>
  http.post<{ body: { instance_name: string; qr: string | null; pairing_code: string | null } }>(
    `/v1/evolution/branches/${branchId}/instance`,
  )

export const evolutionConnect = (branchId: number) =>
  http.get<{ body: { state: string | null; qr: string | null; pairing_code: string | null } }>(
    `/v1/evolution/branches/${branchId}/connect`,
  )

export const evolutionStatus = (branchId: number) =>
  http.get<{ body: { state: string } }>(`/v1/evolution/branches/${branchId}/status`)

export const evolutionLogout = (branchId: number) => http.post(`/v1/evolution/branches/${branchId}/logout`)

export const evolutionTest = (branchId: number, number: string) =>
  http.post(`/v1/evolution/branches/${branchId}/test`, { number })
