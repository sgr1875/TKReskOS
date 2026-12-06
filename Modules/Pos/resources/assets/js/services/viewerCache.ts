import { http } from '@/modules/core/api/http.ts'
import { indexedDbEngine } from '@/modules/core/services/IndexedDbEngine.ts'

const PREFIX = 'pos_viewer_cache:'

/**
 * GET that answers from the saved copy at once when one exists, then refreshes the copy from the server
 * in the background. The screen shows the saved data first; the next open shows the refreshed data.
 * Only successful responses are saved. Order placement is not cached and always needs the server.
 */
export async function cachedGet(url: string, params?: Record<string, unknown>): Promise<{ data: any }> {
  const key = `${PREFIX}${url}?${JSON.stringify(params ?? {})}`
  const stored = await indexedDbEngine.getItem(key).catch(() => null)

  const refresh = http.get(url, { params }).then((res) => {
    indexedDbEngine.setItems({ [key]: JSON.stringify(res.data) }).catch(() => undefined)
    return res
  })

  if (stored) {
    refresh.catch(() => undefined)
    return { data: JSON.parse(stored) }
  }
  return refresh
}
