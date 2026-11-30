<script lang="ts" setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import {
  type AggregatorPlatformId,
  type ItemMapChange,
  type ItemMapWorkspace,
  type UnmappedItem,
  type WorkspaceProduct,
  getAggregatorItemMapWorkspace,
  getAggregatorUnmappedItems,
  saveAggregatorItemMapWorkspace,
} from '@/modules/order/api/aggregator.api.ts'

const PLATFORMS: AggregatorPlatformId[] = ['swiggy', 'zomato']

const loading = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const notice = ref<string | null>(null)
const summary = ref<ItemMapWorkspace['summary']>({ products: 0, swiggy_mapped: 0, zomato_mapped: 0 })

// Items that blocked orders and still have no mapping, with the product picked for each.
const unmapped = ref<UnmappedItem[]>([])
const unmappedPick = ref<Record<string, number | null>>({})
const unmappedKey = (item: UnmappedItem) => `${item.platform}|${item.external_item_id}`

const products = ref<WorkspaceProduct[]>([])
// Draft ids per product and platform. The saved ids stay in `saved` so unchanged rows are not sent.
const draft = ref<Record<string, string>>({})
const saved = ref<Record<string, string>>({})

const search = ref('')
const filter = ref<'all' | 'unmapped_swiggy' | 'unmapped_zomato' | 'unmapped_any'>('all')

// Paste panel: "Product name, platform id" per line, filled into the draft. Nothing is saved until Save.
const pasteOpen = ref(false)
const pastePlatform = ref<AggregatorPlatformId>('swiggy')
const pasteText = ref('')
const pasteReport = ref<string | null>(null)

const key = (productId: number, platform: AggregatorPlatformId) => `${productId}:${platform}`

function isDirty(productId: number, platform: AggregatorPlatformId): boolean {
  const k = key(productId, platform)
  return (draft.value[k] ?? '').trim() !== (saved.value[k] ?? '')
}

const dirtyCount = computed(() => products.value.reduce(
  (count, p) => count + PLATFORMS.filter(platform => isDirty(p.product_id, platform)).length,
  0,
))
const dirty = computed(() => dirtyCount.value > 0)

const visible = computed(() => {
  const q = search.value.trim().toLowerCase()
  return products.value.filter(p => {
    if (q && !p.name.toLowerCase().includes(q)) return false
    const swiggyMissing = !(draft.value[key(p.product_id, 'swiggy')] ?? '').trim()
    const zomatoMissing = !(draft.value[key(p.product_id, 'zomato')] ?? '').trim()
    if (filter.value === 'unmapped_swiggy') return swiggyMissing
    if (filter.value === 'unmapped_zomato') return zomatoMissing
    if (filter.value === 'unmapped_any') return swiggyMissing || zomatoMissing
    return true
  })
})

function errorMessage(e: unknown, fallback: string): string {
  const data = (e as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } }).response?.data
  return data?.errors?.changes?.join(' ') || data?.message || fallback
}

async function load() {
  loading.value = true
  error.value = null
  try {
    const { data } = await getAggregatorItemMapWorkspace()
    products.value = data.body.products
    summary.value = data.body.summary
    const next: Record<string, string> = {}
    for (const p of data.body.products) {
      next[key(p.product_id, 'swiggy')] = p.swiggy_external_id ?? ''
      next[key(p.product_id, 'zomato')] = p.zomato_external_id ?? ''
    }
    saved.value = { ...next }
    draft.value = { ...next }
    await loadUnmapped()
  } catch (e) {
    error.value = errorMessage(e, 'Could not load the item map.')
  } finally {
    loading.value = false
  }
}

async function loadUnmapped() {
  try {
    const { data } = await getAggregatorUnmappedItems()
    unmapped.value = data.body.items
  } catch (e) {
    error.value = errorMessage(e, 'Could not load the unmapped items.')
  }
}

// Maps one blocked platform item to the chosen product. The server applies the same conflict checks as Save.
async function mapUnmapped(item: UnmappedItem) {
  const productId = unmappedPick.value[unmappedKey(item)]
  if (!productId) return
  saving.value = true
  error.value = null
  notice.value = null
  try {
    await saveAggregatorItemMapWorkspace([{ product_id: productId, platform: item.platform, external_item_id: item.external_item_id }])
    notice.value = `Mapped ${item.external_item_id}. Its orders can be accepted again.`
    unmappedPick.value[unmappedKey(item)] = null
    await load()
  } catch (e) {
    error.value = errorMessage(e, `Could not map ${item.external_item_id}.`)
  } finally {
    saving.value = false
  }
}

function productOptions(item: UnmappedItem) {
  return products.value.map(p => {
    const current = item.platform === 'swiggy' ? p.swiggy_external_id : p.zomato_external_id
    return {
      title: current ? `${p.name} (replaces ${current})` : p.name,
      value: p.product_id,
    }
  })
}

function discard() {
  draft.value = { ...saved.value }
  pasteReport.value = null
}

async function save() {
  if (!dirty.value || saving.value) return
  const changes: ItemMapChange[] = []
  for (const p of products.value) {
    for (const platform of PLATFORMS) {
      if (!isDirty(p.product_id, platform)) continue
      const value = (draft.value[key(p.product_id, platform)] ?? '').trim()
      changes.push({ product_id: p.product_id, platform, external_item_id: value === '' ? null : value })
    }
  }

  saving.value = true
  error.value = null
  notice.value = null
  try {
    const { data } = await saveAggregatorItemMapWorkspace(changes)
    notice.value = data.message || `Saved ${data.body.saved} mapping(s).`
    await load()
  } catch (e) {
    // The server rejects the whole batch on any conflict, so the draft stays for correction.
    error.value = errorMessage(e, 'Could not save the item map. Nothing was changed.')
  } finally {
    saving.value = false
  }
}

function applyPaste() {
  pasteReport.value = null
  const byName = new Map(products.value.map(p => [p.name.trim().toLowerCase(), p.product_id]))
  const unmatched: string[] = []
  let applied = 0
  for (const raw of pasteText.value.split(/\r?\n/)) {
    const line = raw.trim()
    if (line === '') continue
    // Accept "Name, id", "Name<TAB>id" or "Name - id". The id is the last field.
    const parts = line.split(/\t|,| - /).map(s => s.trim()).filter(Boolean)
    const id = parts.length > 1 ? parts[parts.length - 1] : ''
    const name = parts.length > 1 ? parts.slice(0, -1).join(' ').toLowerCase() : ''
    const productId = byName.get(name)
    if (!productId || id === '') {
      unmatched.push(line)
      continue
    }
    draft.value[key(productId, pastePlatform.value)] = id
    applied++
  }
  pasteReport.value = `Filled ${applied} row(s). Save to apply.${unmatched.length ? ` Not matched: ${unmatched.join('; ')}` : ''}`
}

// Alt+S saves the item map. Nothing happens when there are no changes.
function onAltS(event: KeyboardEvent) {
  if (!event.altKey || event.key.toLowerCase() !== 's' || event.ctrlKey || event.metaKey) return
  event.preventDefault()
  save()
}

onMounted(() => {
  load()
  window.addEventListener('keydown', onAltS)
})
onBeforeUnmount(() => window.removeEventListener('keydown', onAltS))
</script>

<template>
  <div class="aggregator-page">
    <div class="aggregator-page__bar">
      <div>
        <h1 class="aggregator-page__title">Item map</h1>
        <p class="aggregator-page__hint">
          Enter each product's Swiggy and Zomato item id. Orders with an unmapped item are rejected. Nothing changes
          until you save.
        </p>
      </div>
      <div class="aggregator-page__actions">
        <VBtn
          variant="text"
          :disabled="!dirty || saving"
          @click="discard"
        >
          Discard
        </VBtn>
        <VBtn
          color="primary"
          :loading="saving"
          :disabled="!dirty"
          @click="save"
        >
          Save changes (Alt+S)
        </VBtn>
      </div>
    </div>

    <div class="aggregator-summary">
      <span>Products: <strong>{{ summary.products }}</strong></span>
      <span>Swiggy mapped: <strong>{{ summary.swiggy_mapped }}/{{ summary.products }}</strong></span>
      <span>Zomato mapped: <strong>{{ summary.zomato_mapped }}/{{ summary.products }}</strong></span>
      <span
        v-if="dirty"
        class="aggregator-summary__dirty"
      >{{ dirtyCount }} unsaved change(s)</span>
    </div>

    <VAlert
      v-if="error"
      type="error"
      variant="tonal"
      closable
      @click:close="error = null"
    >
      {{ error }}
    </VAlert>
    <VAlert
      v-if="notice"
      type="success"
      variant="tonal"
      closable
      @click:close="notice = null"
    >
      {{ notice }}
    </VAlert>

    <section
      v-if="unmapped.length"
      class="aggregator-card aggregator-card--alert"
    >
      <h2>Unmapped items blocking orders ({{ unmapped.length }})</h2>
      <p class="aggregator-page__hint">
        Orders with these items were rejected. Pick the product each item belongs to and click Map. The rejected
        orders are not recreated automatically; the customer will need to order again.
      </p>
      <div class="aggregator-table-wrap">
        <table class="aggregator-table">
          <thead>
            <tr>
              <th>Platform</th>
              <th>Platform item id</th>
              <th class="num">Orders blocked</th>
              <th class="num">Units</th>
              <th>Last seen</th>
              <th>Map to product</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="item in unmapped"
              :key="unmappedKey(item)"
            >
              <td class="capitalize">{{ item.platform }}</td>
              <td><code>{{ item.external_item_id }}</code></td>
              <td class="num">{{ item.orders }}</td>
              <td class="num">{{ item.qty }}</td>
              <td>{{ item.last_seen ? item.last_seen.slice(0, 16).replace('T', ' ') : '—' }}</td>
              <td class="pick">
                <VSelect
                  v-model="unmappedPick[unmappedKey(item)]"
                  :items="productOptions(item)"
                  item-title="title"
                  item-value="value"
                  placeholder="Choose product"
                  density="compact"
                  variant="outlined"
                  hide-details
                />
              </td>
              <td>
                <VBtn
                  size="small"
                  color="primary"
                  variant="flat"
                  :disabled="!unmappedPick[unmappedKey(item)] || saving"
                  @click="mapUnmapped(item)"
                >
                  Map
                </VBtn>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section class="aggregator-card">
      <div class="aggregator-filters">
        <VTextField
          v-model="search"
          label="Search product"
          density="compact"
          hide-details
          clearable
        />
        <VSelect
          v-model="filter"
          label="Show"
          density="compact"
          hide-details
          :items="[
            { title: 'All products', value: 'all' },
            { title: 'Missing Swiggy id', value: 'unmapped_swiggy' },
            { title: 'Missing Zomato id', value: 'unmapped_zomato' },
            { title: 'Missing either id', value: 'unmapped_any' },
          ]"
        />
        <VBtn
          variant="tonal"
          color="primary"
          @click="pasteOpen = !pasteOpen"
        >
          {{ pasteOpen ? 'Hide paste panel' : 'Paste many ids' }}
        </VBtn>
      </div>

      <div
        v-if="pasteOpen"
        class="aggregator-paste"
      >
        <p class="aggregator-page__hint">
          One product per line as "Product name, platform id" (a tab or " - " also works). Names must match a product
          exactly, ignoring case.
        </p>
        <div class="aggregator-paste__controls">
          <VSelect
            v-model="pastePlatform"
            label="Platform"
            density="compact"
            hide-details
            :items="[
              { title: 'Swiggy', value: 'swiggy' },
              { title: 'Zomato', value: 'zomato' },
            ]"
          />
        </div>
        <VTextarea
          v-model="pasteText"
          label="Product name, platform id"
          rows="5"
          auto-grow
          variant="outlined"
          density="compact"
        />
        <div class="aggregator-paste__footer">
          <VBtn
            color="primary"
            variant="flat"
            :disabled="!pasteText.trim()"
            @click="applyPaste"
          >
            Fill table
          </VBtn>
          <span
            v-if="pasteReport"
            class="aggregator-page__hint"
          >{{ pasteReport }}</span>
        </div>
      </div>

      <div class="aggregator-table-wrap">
        <table class="aggregator-table">
          <thead>
            <tr>
              <th>Product</th>
              <th class="num">POS price</th>
              <th class="num">Swiggy price</th>
              <th>Swiggy item id</th>
              <th class="num">Zomato price</th>
              <th>Zomato item id</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="p in visible"
              :key="p.product_id"
              :class="{ 'row-dirty': isDirty(p.product_id, 'swiggy') || isDirty(p.product_id, 'zomato') }"
            >
              <td>
                <div class="product-name">{{ p.name }}</div>
                <div class="aggregator-page__hint">#{{ p.product_id }}</div>
              </td>
              <td class="num">{{ p.price }}</td>
              <td class="num">{{ p.swiggy_price ?? '—' }}</td>
              <td>
                <VTextField
                  v-model="draft[key(p.product_id, 'swiggy')]"
                  density="compact"
                  variant="outlined"
                  hide-details
                  placeholder="Not mapped"
                />
              </td>
              <td class="num">{{ p.zomato_price ?? '—' }}</td>
              <td>
                <VTextField
                  v-model="draft[key(p.product_id, 'zomato')]"
                  density="compact"
                  variant="outlined"
                  hide-details
                  placeholder="Not mapped"
                />
              </td>
            </tr>
            <tr v-if="!visible.length && !loading">
              <td
                colspan="6"
                class="aggregator-table__empty"
              >
                No products match this view.
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>

<style scoped>
.aggregator-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.aggregator-page__bar {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  flex-wrap: wrap;
}
.aggregator-page__actions {
  display: flex;
  gap: 8px;
  align-items: center;
}
.aggregator-page__title {
  font-size: 1.5rem;
  font-weight: 700;
  color: rgb(var(--v-theme-on-background));
}
.aggregator-page__hint {
  color: rgb(var(--v-theme-on-surface), 0.7);
  font-size: 0.875rem;
}
.aggregator-summary {
  display: flex;
  gap: 18px;
  flex-wrap: wrap;
  font-size: 0.9rem;
  color: #526174;
}
.aggregator-summary__dirty {
  color: #b35400;
  font-weight: 600;
}
.aggregator-card {
  background: #fff;
  border: 1px solid #e3ebe5;
  border-top: 3px solid rgb(var(--v-theme-secondary));
  border-radius: 12px;
  padding: 16px;
}
.aggregator-card--alert {
  border-top-color: #e8590c;
}
.aggregator-card h2 {
  font-size: 1.05rem;
  font-weight: 650;
  margin-bottom: 4px;
}
.aggregator-table .pick {
  min-width: 260px;
}
.capitalize {
  text-transform: capitalize;
}
.aggregator-filters {
  display: grid;
  grid-template-columns: minmax(200px, 2fr) minmax(180px, 1fr) auto;
  gap: 12px;
  align-items: center;
  margin-bottom: 12px;
}
.aggregator-paste {
  border: 1px dashed #b7d3bf;
  border-radius: 10px;
  padding: 12px;
  margin-bottom: 12px;
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.aggregator-paste__controls {
  max-width: 260px;
}
.aggregator-paste__footer {
  display: flex;
  gap: 12px;
  align-items: center;
  flex-wrap: wrap;
}
.aggregator-table-wrap {
  overflow-x: auto;
}
.aggregator-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.875rem;
}
.aggregator-table th,
.aggregator-table td {
  padding: 8px 10px;
  border-bottom: 1px solid #edf2ee;
  text-align: left;
  vertical-align: middle;
}
.aggregator-table th {
  color: #526174;
  font-weight: 650;
  background: #f8fbf9;
}
.aggregator-table .num {
  text-align: right;
  white-space: nowrap;
}
.aggregator-table__empty {
  text-align: center;
  color: #6b7a70;
  padding: 24px;
}
.product-name {
  font-weight: 600;
  color: #1b2a20;
}
.row-dirty {
  background: #fff8ef;
}
@media (max-width: 900px) {
  .aggregator-filters {
    grid-template-columns: 1fr;
  }
}
</style>
