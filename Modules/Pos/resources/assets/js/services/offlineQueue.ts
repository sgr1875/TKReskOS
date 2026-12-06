/**
 * Local order queue for offline POS. An order stays here with its full payload until the server
 * acknowledges it; removal happens only after a 2xx. The client key is the server's uniqueness check,
 * so a retry after a timeout must return the existing order rather than create a second one.
 */

export type OfflineOrderStatus = 'pending' | 'syncing' | 'review' | 'done'

export interface OfflineOrder {
  key: string
  seq: number
  branchId: number
  createdAt: number
  payload: Record<string, unknown>
  status: OfflineOrderStatus
  attempts: number
  lastError: string | null
  serverOrderId: number | null
}

export interface QueueStore {
  getAll(): Promise<OfflineOrder[]>
  put(order: OfflineOrder): Promise<void>
  remove(key: string): Promise<void>
}

export interface OfflineQueue {
  enqueue(branchId: number, payload: Record<string, unknown>): Promise<OfflineOrder>
  list(): Promise<OfflineOrder[]>
  update(key: string, patch: Partial<OfflineOrder>): Promise<OfflineOrder | null>
  remove(key: string): Promise<void>
}

export function createOfflineQueue(
  store: QueueStore,
  options: { now?: () => number; newKey?: () => string } = {},
): OfflineQueue {
  const now = options.now ?? (() => Date.now())
  const newKey = options.newKey ?? (() => crypto.randomUUID())

  async function list(): Promise<OfflineOrder[]> {
    const all = await store.getAll()
    return all.sort((a, b) => a.seq - b.seq)
  }

  return {
    async enqueue(branchId, payload) {
      const existing = await store.getAll()
      const seq = existing.reduce((max, order) => Math.max(max, order.seq), 0) + 1
      const order: OfflineOrder = {
        key: newKey(),
        seq,
        branchId,
        createdAt: now(),
        payload,
        status: 'pending',
        attempts: 0,
        lastError: null,
        serverOrderId: null,
      }
      await store.put(order)
      return order
    },

    list,

    async update(key, patch) {
      const current = (await store.getAll()).find((order) => order.key === key)
      if (!current) return null
      const next = { ...current, ...patch, key: current.key, seq: current.seq }
      await store.put(next)
      return next
    },

    async remove(key) {
      await store.remove(key)
    },
  }
}

const DB_NAME = 'tk-offline-pos'
const DB_VERSION = 1
const ORDERS_STORE = 'orders'
const SNAPSHOT_STORE = 'menu_snapshots'

function openDatabase(): Promise<IDBDatabase> {
  return new Promise((resolve, reject) => {
    const request = indexedDB.open(DB_NAME, DB_VERSION)
    request.onupgradeneeded = () => {
      const db = request.result
      if (!db.objectStoreNames.contains(ORDERS_STORE)) {
        db.createObjectStore(ORDERS_STORE, { keyPath: 'key' })
      }
      if (!db.objectStoreNames.contains(SNAPSHOT_STORE)) {
        db.createObjectStore(SNAPSHOT_STORE, { keyPath: 'key' })
      }
    }
    request.onsuccess = () => resolve(request.result)
    request.onerror = () => reject(request.error)
  })
}

function runRequest<T>(request: IDBRequest<T>): Promise<T> {
  return new Promise((resolve, reject) => {
    request.onsuccess = () => resolve(request.result)
    request.onerror = () => reject(request.error)
  })
}

let databasePromise: Promise<IDBDatabase> | null = null

function database(): Promise<IDBDatabase> {
  databasePromise ??= openDatabase()
  return databasePromise
}

async function withStore<T>(
  storeName: string,
  mode: IDBTransactionMode,
  run: (store: IDBObjectStore) => IDBRequest<T>,
): Promise<T> {
  const db = await database()
  const transaction = db.transaction(storeName, mode)
  const result = await runRequest(run(transaction.objectStore(storeName)))
  await new Promise<void>((resolve, reject) => {
    transaction.oncomplete = () => resolve()
    transaction.onerror = () => reject(transaction.error)
    transaction.onabort = () => reject(transaction.error)
  })
  return result
}

export const indexedDbOrderStore: QueueStore = {
  async getAll() {
    return withStore<OfflineOrder[]>(ORDERS_STORE, 'readonly', (store) => store.getAll())
  },
  async put(order) {
    await withStore(ORDERS_STORE, 'readwrite', (store) => store.put(order))
  },
  async remove(key) {
    await withStore(ORDERS_STORE, 'readwrite', (store) => store.delete(key))
  },
}

export interface MenuSnapshot {
  key: string
  branchId: number
  menuId: number
  savedAt: number
  data: unknown
}

export async function saveMenuSnapshot(branchId: number, menuId: number, data: unknown): Promise<void> {
  const record: MenuSnapshot = {
    key: `${branchId}:${menuId}`,
    branchId,
    menuId,
    savedAt: Date.now(),
    data,
  }
  await withStore(SNAPSHOT_STORE, 'readwrite', (store) => store.put(record))
}

export async function loadMenuSnapshot(branchId: number, menuId: number): Promise<MenuSnapshot | null> {
  const record = await withStore<MenuSnapshot | undefined>(SNAPSHOT_STORE, 'readonly', (store) =>
    store.get(`${branchId}:${menuId}`),
  )
  return record ?? null
}
