import { describe, expect, it } from 'vitest'
import { createOfflineQueue, type OfflineOrder, type QueueStore } from './offlineQueue.ts'

function memoryStore(): QueueStore & { rows: Map<string, OfflineOrder> } {
  const rows = new Map<string, OfflineOrder>()
  return {
    rows,
    async getAll() {
      return [...rows.values()].map((row) => structuredClone(row))
    },
    async put(order) {
      rows.set(order.key, structuredClone(order))
    },
    async remove(key) {
      rows.delete(key)
    },
  }
}

function sequentialKeys() {
  let n = 0
  return () => `key-${++n}`
}

describe('offline order queue', () => {
  it('keeps orders in creation order with their full payload', async () => {
    const queue = createOfflineQueue(memoryStore(), { now: () => 1000, newKey: sequentialKeys() })
    await queue.enqueue(7, { items: [{ product_id: 1 }] })
    await queue.enqueue(7, { items: [{ product_id: 2 }] })

    const orders = await queue.list()
    expect(orders.map((o) => o.key)).toEqual(['key-1', 'key-2'])
    expect(orders[0].payload).toEqual({ items: [{ product_id: 1 }] })
    expect(orders[0].status).toBe('pending')
    expect(orders[0].branchId).toBe(7)
  })

  it('keeps the order until it is explicitly removed after acknowledgement', async () => {
    const store = memoryStore()
    const queue = createOfflineQueue(store, { now: () => 1, newKey: sequentialKeys() })
    await queue.enqueue(1, {})
    await queue.update('key-1', { status: 'syncing', attempts: 1 })
    expect((await queue.list())[0].status).toBe('syncing')

    await queue.remove('key-1')
    expect(await queue.list()).toEqual([])
  })

  it('moves a mismatched order to review without losing it', async () => {
    const queue = createOfflineQueue(memoryStore(), { now: () => 1, newKey: sequentialKeys() })
    await queue.enqueue(1, { total: 100 })
    const updated = await queue.update('key-1', {
      status: 'review',
      lastError: 'server total 105',
    })

    expect(updated?.status).toBe('review')
    expect((await queue.list())[0].payload).toEqual({ total: 100 })
  })

  it('returns null when updating an unknown key and cannot change the key or order', async () => {
    const queue = createOfflineQueue(memoryStore(), { now: () => 1, newKey: sequentialKeys() })
    await queue.enqueue(1, {})
    expect(await queue.update('missing', { status: 'done' })).toBeNull()

    const updated = await queue.update('key-1', { key: 'other', seq: 99 } as Partial<OfflineOrder>)
    expect(updated?.key).toBe('key-1')
    expect(updated?.seq).toBe(1)
  })

  it('survives a simulated reload because state lives only in the store', async () => {
    const store = memoryStore()
    const first = createOfflineQueue(store, { now: () => 1, newKey: sequentialKeys() })
    await first.enqueue(3, { items: [] })

    const afterReload = createOfflineQueue(store, { now: () => 2, newKey: sequentialKeys() })
    const orders = await afterReload.list()
    expect(orders).toHaveLength(1)
    expect(orders[0].branchId).toBe(3)
  })
})
