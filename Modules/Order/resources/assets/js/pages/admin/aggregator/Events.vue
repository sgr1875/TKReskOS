<script lang="ts" setup>
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import {
  type AggregatorEvent,
  type AggregatorOutboxRow,
  listAggregatorEvents,
  listAggregatorOutbox,
  simulateAggregatorOrder,
} from '@/modules/order/api/aggregator.api.ts'

const router = useRouter()

const events = ref<AggregatorEvent[]>([])
const outbox = ref<AggregatorOutboxRow[]>([])
const platform = ref<string | null>(null)
const status = ref<string | null>(null)
const loading = ref(false)
const error = ref<string | null>(null)

const platformOptions = [
  { title: 'All platforms', value: null },
  { title: 'Swiggy', value: 'swiggy' },
  { title: 'Zomato', value: 'zomato' },
]
const statusOptions = [
  { title: 'Any status', value: null },
  { title: 'Processed', value: 'processed' },
  { title: 'Failed', value: 'failed' },
  { title: 'Ignored', value: 'ignored' },
]

// Test order panel (inline, no dialog). Runs the same intake as the platform webhook.
const showSimulate = ref(false)
const simPlatform = ref<'swiggy' | 'zomato'>('swiggy')
const simOutlet = ref('15')
const simItems = ref('SW-IDLI-12 x1')
const simResult = ref<string | null>(null)
const simulating = ref(false)

function errorMessage(e: unknown, fallback: string): string {
  return (e as { response?: { data?: { message?: string } } }).response?.data?.message || fallback
}

async function load() {
  loading.value = true
  error.value = null
  try {
    const [ev, ob] = await Promise.all([
      listAggregatorEvents({ platform: platform.value ?? undefined, status: status.value ?? undefined }),
      listAggregatorOutbox(),
    ])
    events.value = ev.data.body.events
    outbox.value = ob.data.body.outbox
  } catch (e) {
    error.value = errorMessage(e, 'Could not load online orders.')
  } finally {
    loading.value = false
  }
}

// Lines look like "SW-IDLI-12 x2" or "SW-IDLI-12". Quantity defaults to 1.
function parseItems(text: string) {
  return text
    .split('\n')
    .map((line) => line.trim())
    .filter(Boolean)
    .map((line) => {
      const match = line.match(/^(.+?)(?:\s*x\s*(\d+))?$/i)
      return { external_item_id: (match?.[1] ?? line).trim(), qty: Number(match?.[2] ?? 1) }
    })
}

async function runSimulate() {
  simulating.value = true
  simResult.value = null
  error.value = null
  try {
    const { data } = await simulateAggregatorOrder({
      platform: simPlatform.value,
      outlet_id: Number(simOutlet.value),
      items: parseItems(simItems.value),
    })
    const result = data.body.result
    simResult.value = result.status === 'processed'
      ? `Order ${result.order_id} sent to the kitchen.`
      : `Not created: ${result.error ?? result.status}`
    await load()
  } catch (e) {
    error.value = errorMessage(e, 'Could not create the test order.')
  } finally {
    simulating.value = false
  }
}

function openOrder(id: number | null) {
  if (id) router.push({ name: 'admin.orders.index', query: { search: String(id) } })
}

onMounted(load)
</script>

<template>
  <div class="aggregator-page">
    <div class="aggregator-page__bar">
      <div>
        <h1 class="aggregator-page__title">Online orders</h1>
        <p class="aggregator-page__hint">Swiggy and Zomato orders received, and the status updates waiting to be sent.</p>
      </div>
      <div class="aggregator-page__actions">
        <VBtn
          variant="tonal"
          prepend-icon="tabler-flask"
          @click="showSimulate = !showSimulate"
        >
          {{ showSimulate ? 'Hide test order' : 'Test order' }}
        </VBtn>
        <VBtn
          variant="outlined"
          prepend-icon="tabler-refresh"
          :loading="loading"
          @click="load"
        >
          Refresh
        </VBtn>
      </div>
    </div>

    <VAlert
      v-if="error"
      type="error"
      variant="tonal"
      class="mb-4"
    >
      {{ error }}
    </VAlert>

    <section
      v-if="showSimulate"
      class="aggregator-card"
    >
      <h2>Test order</h2>
      <p class="aggregator-page__hint">
        Creates a real order for the outlet through the same intake as the platform webhook. Use mapped item ids only.
      </p>
      <div class="aggregator-form">
        <VSelect
          v-model="simPlatform"
          label="Platform"
          :items="[{ title: 'Swiggy', value: 'swiggy' }, { title: 'Zomato', value: 'zomato' }]"
          density="compact"
        />
        <VTextField
          v-model="simOutlet"
          label="Outlet (branch id)"
          inputmode="numeric"
          density="compact"
        />
        <VTextarea
          v-model="simItems"
          class="aggregator-form__wide"
          label="Items, one per line (item id x quantity)"
          rows="3"
          density="compact"
        />
      </div>
      <div class="aggregator-form__footer">
        <VBtn
          color="primary"
          :loading="simulating"
          :disabled="!simItems.trim()"
          @click="runSimulate"
        >
          Send test order
        </VBtn>
        <span
          v-if="simResult"
          class="aggregator-page__hint"
        >{{ simResult }}</span>
      </div>
    </section>

    <section class="aggregator-card">
      <div class="aggregator-filters">
        <h2>Received events</h2>
        <VSelect
          v-model="platform"
          :items="platformOptions"
          density="compact"
          hide-details
          style="max-width: 200px"
          @update:model-value="load"
        />
        <VSelect
          v-model="status"
          :items="statusOptions"
          density="compact"
          hide-details
          style="max-width: 200px"
          @update:model-value="load"
        />
      </div>
      <div class="aggregator-table-wrap">
        <table class="aggregator-table">
          <thead>
            <tr>
              <th>Received</th>
              <th>Platform</th>
              <th>Platform order</th>
              <th>Status</th>
              <th>Order</th>
              <th>Note</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="event in events"
              :key="event.id"
            >
              <td>{{ event.created_at }}</td>
              <td class="capitalize">{{ event.platform }}</td>
              <td>{{ event.platform_order_id ?? event.event_id }}</td>
              <td>
                <span
                  class="aggregator-badge"
                  :class="`aggregator-badge--${event.status}`"
                >{{ event.status }}</span>
              </td>
              <td>
                <a
                  v-if="event.order_id"
                  href="#"
                  @click.prevent="openOrder(event.order_id)"
                >#{{ event.order_id }}</a>
                <span v-else>—</span>
              </td>
              <td class="aggregator-table__note">{{ event.error ?? '' }}</td>
            </tr>
            <tr v-if="!events.length">
              <td
                colspan="6"
                class="aggregator-table__empty"
              >
                No online orders yet.
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section class="aggregator-card">
      <h2>Updates to send to the platforms</h2>
      <p class="aggregator-page__hint">Order status and menu updates. Pending rows are sent by the dispatcher command.</p>
      <div class="aggregator-table-wrap">
        <table class="aggregator-table">
          <thead>
            <tr>
              <th>Queued</th>
              <th>Platform</th>
              <th>Type</th>
              <th>Status</th>
              <th>Attempts</th>
              <th>Last error</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in outbox"
              :key="row.id"
            >
              <td>{{ row.created_at }}</td>
              <td class="capitalize">{{ row.platform }}</td>
              <td>{{ row.kind === 'order_status' ? 'Order status' : 'Menu' }}</td>
              <td>
                <span
                  class="aggregator-badge"
                  :class="`aggregator-badge--${row.status}`"
                >{{ row.status }}</span>
              </td>
              <td>{{ row.attempts }}</td>
              <td class="aggregator-table__note">{{ row.last_error ?? '' }}</td>
            </tr>
            <tr v-if="!outbox.length">
              <td
                colspan="6"
                class="aggregator-table__empty"
              >
                Nothing queued.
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
.aggregator-page__title {
  font-size: 1.5rem;
  font-weight: 700;
  color: rgb(var(--v-theme-on-background));
}
.aggregator-page__hint {
  color: rgb(var(--v-theme-on-surface), 0.7);
  font-size: 0.875rem;
}
.aggregator-page__actions {
  display: flex;
  gap: 8px;
}
.aggregator-card {
  background: #fff;
  border: 1px solid #e3ebe5;
  border-top: 3px solid rgb(var(--v-theme-secondary));
  border-radius: 12px;
  padding: 16px;
}
.aggregator-card h2 {
  font-size: 1.125rem;
  font-weight: 650;
  margin-bottom: 8px;
}
.aggregator-form {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 12px;
  margin-top: 8px;
}
.aggregator-form__wide {
  grid-column: 1 / -1;
}
.aggregator-form__footer {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-top: 12px;
}
.aggregator-filters {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
  margin-bottom: 8px;
}
.aggregator-filters h2 {
  margin-right: auto;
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
  vertical-align: top;
}
.aggregator-table th {
  color: #526174;
  font-weight: 650;
  background: #f8fbf9;
}
.aggregator-table__note {
  color: #b42a3b;
  max-width: 420px;
}
.aggregator-table__empty {
  text-align: center;
  color: #6b7a70;
  padding: 24px;
}
.aggregator-badge {
  display: inline-block;
  padding: 2px 8px;
  border-radius: 999px;
  font-size: 0.75rem;
  font-weight: 650;
  background: #eef2f0;
  color: #3d4f43;
}
.aggregator-badge--processed,
.aggregator-badge--sent {
  background: #e3f5ea;
  color: #18754d;
}
.aggregator-badge--failed {
  background: #fde8ea;
  color: #b42a3b;
}
.aggregator-badge--pending {
  background: #fff4e0;
  color: #925607;
}
.capitalize {
  text-transform: capitalize;
}
</style>
