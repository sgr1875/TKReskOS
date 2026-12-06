import { http } from '@/modules/core/api/http.ts'

// Paths are relative to the API base (/api), so '/v1/...' is /api/v1/...
export interface OnlineChannel {
  key: 'whatsapp' | 'website' | 'swiggy' | 'zomato'
  label: string
  accepting: boolean
}

export async function getOnlineChannels(): Promise<OnlineChannel[]> {
  return (await http.get('/v1/online-channels')).data.body
}

export async function setOnlineChannel(key: string, accepting: boolean): Promise<OnlineChannel[]> {
  return (await http.put(`/v1/online-channels/${key}`, { accepting })).data.body
}
