import { http } from '@/modules/core/api/http.ts'

export type AggregatorPlatformId = 'swiggy' | 'zomato'

export type AggregatorEvent = {
  id: number
  platform: AggregatorPlatformId
  event_id: string
  type: string
  platform_order_id: string | null
  status: 'received' | 'processed' | 'failed' | 'ignored'
  order_id: number | null
  error: string | null
  created_at: string
}

export type AggregatorOutboxRow = {
  id: number
  platform: AggregatorPlatformId
  kind: string
  order_id: number | null
  status: 'pending' | 'sent' | 'failed'
  attempts: number
  last_error: string | null
  sent_at: string | null
  created_at: string
}

export type AggregatorItemMap = {
  id: number
  platform: AggregatorPlatformId
  external_item_id: string
  product_id: number
  product_name: string | null
}

export const listAggregatorEvents = (params: { platform?: string; status?: string } = {}) =>
  http.get<{ body: { events: AggregatorEvent[] } }>('/v1/aggregators/events', { params })

export const listAggregatorOutbox = () =>
  http.get<{ body: { outbox: AggregatorOutboxRow[] } }>('/v1/aggregators/outbox')

export const listAggregatorItemMaps = () =>
  http.get<{ body: { item_maps: AggregatorItemMap[] } }>('/v1/aggregators/item-maps')

export const saveAggregatorItemMap = (data: { platform: AggregatorPlatformId; external_item_id: string; product_id: number }) =>
  http.post('/v1/aggregators/item-maps', data)

export const deleteAggregatorItemMap = (id: number) => http.delete(`/v1/aggregators/item-maps/${id}`)

export type WorkspaceProduct = {
  product_id: number
  name: string
  price: number
  swiggy_price: number | null
  zomato_price: number | null
  swiggy_external_id: string | null
  zomato_external_id: string | null
}

export type ItemMapWorkspace = {
  products: WorkspaceProduct[]
  summary: { products: number; swiggy_mapped: number; zomato_mapped: number }
}

export type ItemMapChange = { product_id: number; platform: AggregatorPlatformId; external_item_id: string | null }

export type UnmappedItem = {
  platform: AggregatorPlatformId
  external_item_id: string
  orders: number
  qty: number
  last_seen: string | null
  sample_orders: string[]
}

export const getAggregatorUnmappedItems = () =>
  http.get<{ body: { items: UnmappedItem[] } }>('/v1/aggregators/item-maps/unmapped')

export const getAggregatorItemMapWorkspace = () =>
  http.get<{ body: ItemMapWorkspace }>('/v1/aggregators/item-maps/workspace')

export const saveAggregatorItemMapWorkspace = (changes: ItemMapChange[]) =>
  http.put<{ body: { saved: number; cleared: number } }>('/v1/aggregators/item-maps/workspace', { changes })

export const simulateAggregatorOrder = (data: {
  platform: AggregatorPlatformId
  outlet_id: number
  items: { external_item_id: string; qty: number }[]
}) => http.post<{ body: { result: { status: string; order_id?: number; error?: string } } }>('/v1/aggregators/simulate', data)
