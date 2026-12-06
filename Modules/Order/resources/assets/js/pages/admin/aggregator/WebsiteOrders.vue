<script lang="ts" setup>
import { onMounted, ref } from 'vue'
import {
  acceptWebsiteOrder,
  cancelWebsiteOrder,
  confirmWebsiteOrderPayment,
  listWebsiteOrders,
  type WebsiteOrderRow,
} from '@/modules/order/api/websiteOrder.api.ts'

const rows = ref<WebsiteOrderRow[]>([])
const loading = ref(false)
const error = ref<string | null>(null)
const info = ref<string | null>(null)
const busyId = ref<number | null>(null)
// Cancel asks inline first, like the WhatsApp queue, so a stray click does not cancel an order.
const cancelAskId = ref<number | null>(null)

const headers = [
  { title: 'Reference', key: 'reference_no' },
  { title: 'Time', key: 'created_at' },
  { title: 'Customer', key: 'phone' },
  { title: 'Type', key: 'type' },
  { title: 'Items', key: 'items', align: 'end' as const },
  { title: 'Total', key: 'total', align: 'end' as const },
  { title: 'Status', key: 'status' },
  { title: 'Driver', key: 'delivery', sortable: false },
  { title: 'Payment', key: 'payment_status' },
  { title: '', key: 'actions', sortable: false, align: 'end' as const },
]

const money = (v: number) => `₹${Number(v ?? 0).toFixed(2)}`
const timeOf = (v: string) => (v ? v.slice(11, 16) : '')

const canAccept = (r: WebsiteOrderRow) => r.status === 'pending'
const canConfirmPayment = (r: WebsiteOrderRow) => r.payment_status !== 'paid'
// Same rule as the server: unpaid and still open.
const canCancel = (r: WebsiteOrderRow) =>
  r.payment_status !== 'paid' && ['pending', 'confirmed', 'preparing', 'ready'].includes(r.status)

async function load() {
  loading.value = true
  error.value = null
  try {
    const { data } = await listWebsiteOrders()
    rows.value = data.body ?? []
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not load website orders.'
  } finally {
    loading.value = false
  }
}

// Runs one staff action, shows the server's message (which says whether the customer was notified), then reloads.
async function run(row: WebsiteOrderRow, action: (id: number) => Promise<{ data: any }>) {
  busyId.value = row.id
  error.value = null
  info.value = null
  try {
    const { data } = await action(row.id)
    info.value = data.message || `Order ${row.reference_no} updated.`
    cancelAskId.value = null
    await load()
  } catch (e: any) {
    error.value = e?.response?.data?.message || `Could not update order ${row.reference_no}.`
  } finally {
    busyId.value = null
  }
}

onMounted(load)
</script>

<template>
  <div class="web-orders">
    <div class="web-head">
      <div>
        <h1 class="web-title">Website orders</h1>
        <p class="web-hint">
          Orders placed on the website today for this branch. Accepting, confirming payment and cancelling each send the
          customer a WhatsApp message.
        </p>
      </div>
      <VBtn variant="tonal" color="success" prepend-icon="tabler-refresh" :loading="loading" @click="load()">Refresh</VBtn>
    </div>

    <VAlert v-if="error" type="error" variant="tonal" class="mb-4">{{ error }}</VAlert>
    <VAlert v-if="info" type="success" variant="tonal" class="mb-4" closable @click:close="info = null">{{ info }}</VAlert>

    <VDataTable :headers="headers" :items="rows" :loading="loading" :items-per-page="-1" density="compact" hover>
      <template #item.created_at="{ item }">{{ timeOf(item.created_at) }}</template>
      <template #item.phone="{ item }">{{ item.phone || '—' }}</template>
      <template #item.total="{ item }">{{ money(item.total) }}</template>
      <template #item.status="{ item }">
        <VChip size="small" variant="tonal">{{ item.status }}</VChip>
      </template>
      <template #item.delivery="{ item }">
        <span v-if="!item.delivery" class="text-medium-emphasis">Takeaway</span>
        <div v-else-if="item.delivery.driver" class="driver-cell">
          <strong>{{ item.delivery.driver }}</strong>
          <VChip size="x-small" :color="item.delivery.accepted_by === 'driver' ? 'success' : 'primary'" variant="tonal">
            {{ item.delivery.accepted_by === 'driver' ? 'accepted by driver' : 'assigned by staff' }}
          </VChip>
        </div>
        <span v-else-if="item.delivery.status === 'cancelled'" class="text-medium-emphasis">Delivery cancelled</span>
        <span v-else-if="item.delivery.offers_open > 0" class="text-warning">
          Waiting: offered to {{ item.delivery.offers_open }} driver{{ item.delivery.offers_open === 1 ? '' : 's' }}
        </span>
        <span v-else class="text-error">Not offered to any driver (none was online). Assign on Dispatch.</span>
      </template>
      <template #item.actions="{ item }">
        <div class="web-actions">
          <template v-if="cancelAskId === item.id">
            <span class="web-ask">Cancel this order?</span>
            <VBtn
              size="small"
              color="error"
              variant="flat"
              :loading="busyId === item.id"
              @click="run(item, cancelWebsiteOrder)"
            >
              Yes, cancel
            </VBtn>
            <VBtn size="small" variant="text" :disabled="busyId === item.id" @click="cancelAskId = null">Keep order</VBtn>
          </template>
          <template v-else>
            <VBtn
              v-if="canAccept(item)"
              size="small"
              color="success"
              variant="flat"
              :loading="busyId === item.id"
              @click="run(item, acceptWebsiteOrder)"
            >
              Accept
            </VBtn>
            <VBtn
              v-if="canConfirmPayment(item)"
              size="small"
              color="primary"
              variant="tonal"
              :loading="busyId === item.id"
              @click="run(item, confirmWebsiteOrderPayment)"
            >
              Confirm payment
            </VBtn>
            <VBtn
              v-if="canCancel(item)"
              size="small"
              color="error"
              variant="text"
              :disabled="busyId === item.id"
              @click="cancelAskId = item.id"
            >
              Cancel order
            </VBtn>
          </template>
        </div>
      </template>
      <template #no-data>
        <div class="web-empty">No website orders today.</div>
      </template>
    </VDataTable>
  </div>
</template>

<style scoped>
.web-orders {
  padding: 16px;
}
.web-head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  margin-bottom: 16px;
}
.web-title {
  font-size: 1.25rem;
  font-weight: 600;
  margin: 0;
}
.web-hint {
  margin: 4px 0 0;
  opacity: 0.7;
}
.web-actions {
  display: flex;
  justify-content: flex-end;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
}
.web-ask {
  font-size: 0.85rem;
  margin-inline-end: 4px;
}
.web-empty {
  padding: 24px;
  text-align: center;
  opacity: 0.7;
}
</style>
