<script lang="ts" setup>
import { onMounted, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import {
  getDelivery, getFirstBranchId, pauseDelivery, resumeDelivery, retryDelivery, searchDeliveries,
} from '@/modules/delivery/api/delivery.api.ts'

const toast = useToast()
const branchId = ref(0)
const rows = ref<any[]>([])
const q = ref('')
const status = ref<string | null>(null)
const pausedOnly = ref(false)
const date = ref('')
const loading = ref(false)
const detail = ref<any>(null)
const note = ref('')

const statuses = [
  { title: 'All statuses', value: null },
  { title: 'Waiting for a driver', value: 'pending' },
  { title: 'Assigned', value: 'assigned' },
  { title: 'On the way', value: 'picked_up' },
  { title: 'Delivered', value: 'delivered' },
  { title: 'Cancelled', value: 'cancelled' },
]

async function load() {
  if (!branchId.value) return
  loading.value = true
  try {
    rows.value = await searchDeliveries(branchId.value, {
      q: q.value || undefined,
      status: status.value || undefined,
      paused: pausedOnly.value ? 1 : undefined,
      date: date.value || undefined,
    })
  } catch {
    toast.error('Could not load deliveries.')
  } finally {
    loading.value = false
  }
}

async function open(d: any) {
  detail.value = await getDelivery(d.id)
  note.value = ''
}

async function act(fn: () => Promise<any>, ok: string) {
  try {
    await fn()
    toast.success(ok)
    await load()
    if (detail.value) detail.value = await getDelivery(detail.value.id)
  } catch (e: any) {
    toast.error(e?.response?.data?.message || 'Action failed.')
  }
}

const canPause = (d: any) => ['pending', 'assigned', 'picked_up'].includes(d.status) && !d.paused_at
const canRetry = (d: any) => ['pending', 'assigned'].includes(d.status)

let filterTimer: ReturnType<typeof setTimeout> | null = null
watch([q], () => {
  if (filterTimer) clearTimeout(filterTimer)
  filterTimer = setTimeout(load, 300)
})
watch([status, pausedOnly, date], load)

onMounted(async () => {
  branchId.value = await getFirstBranchId()
  await load()
})
</script>

<template>
  <div>
    <div class="d-flex align-center justify-space-between mb-4 flex-wrap gap-2">
      <h4 class="text-h4">Operations</h4>
      <VBtn variant="tonal" :loading="loading" @click="load">Refresh</VBtn>
    </div>

    <VCard class="mb-4">
      <VCardText class="d-flex flex-wrap gap-3 align-center">
        <VTextField v-model="q" label="Search order no, name, phone or address" density="compact" hide-details style="min-width: 280px" clearable />
        <VSelect v-model="status" :items="statuses" item-title="title" item-value="value" density="compact" hide-details style="max-width: 220px" />
        <VTextField v-model="date" type="date" label="Created on" density="compact" hide-details clearable style="max-width: 190px" />
        <VCheckbox v-model="pausedOnly" label="Paused only" hide-details />
      </VCardText>
    </VCard>

    <VCard>
      <VDataTable
        :headers="[
          { title: 'Order', key: 'order_id' },
          { title: 'Customer', key: 'customer_name' },
          { title: 'Address', key: 'address' },
          { title: 'Status', key: 'status' },
          { title: 'Driver', key: 'rider' },
          { title: 'Flags', key: 'flags', sortable: false },
          { title: '', key: 'actions', sortable: false, align: 'end' },
        ]"
        :items="rows"
        item-value="id"
        density="comfortable"
        hover
      >
        <template #item.order_id="{ item }">#{{ item.order_id }}</template>
        <template #item.customer_name="{ item }">{{ item.customer_name || '—' }}<div class="text-caption">{{ item.customer_phone }}</div></template>
        <template #item.address="{ item }"><span class="text-truncate" style="max-width: 260px; display: inline-block">{{ item.address }}</span></template>
        <template #item.rider="{ item }">{{ item.rider?.name || '—' }}</template>
        <template #item.flags="{ item }">
          <VChip v-if="item.paused_at" size="small" color="warning" class="me-1">Paused</VChip>
          <VChip v-if="item.retry_count > 0" size="small" color="info">Sent out {{ item.retry_count }}×</VChip>
        </template>
        <template #item.actions="{ item }">
          <VBtn size="small" variant="text" @click="open(item)">Details</VBtn>
        </template>
        <template #no-data><div class="pa-4 text-medium-emphasis">No deliveries match these filters.</div></template>
      </VDataTable>
    </VCard>

    <VDialog :model-value="!!detail" max-width="720" @update:model-value="v => !v && (detail = null)">
      <VCard v-if="detail">
        <VCardTitle>Order #{{ detail.order_id }} · {{ detail.status }}<VChip v-if="detail.paused_at" size="small" color="warning" class="ms-2">Paused</VChip></VCardTitle>
        <VCardText>
          <div class="mb-2">{{ detail.customer_name || 'Customer' }} · {{ detail.customer_phone }}</div>
          <div class="mb-2">{{ detail.address }}<span v-if="detail.landmark"> · {{ detail.landmark }}</span></div>
          <div class="text-body-2 mb-3">Driver: {{ detail.rider?.name || 'not assigned' }} · Source: {{ detail.source }} · Sent out {{ detail.retry_count }} time(s)</div>

          <div class="d-flex flex-wrap gap-2 mb-4">
            <VTextField v-if="canPause(detail)" v-model="note" label="Pause note (optional)" density="compact" hide-details style="max-width: 260px" />
            <VBtn v-if="canPause(detail)" variant="tonal" color="warning" @click="act(() => pauseDelivery(detail.id, note || undefined), 'Delivery paused.')">Pause</VBtn>
            <VBtn v-if="detail.paused_at" variant="tonal" color="primary" @click="act(() => resumeDelivery(detail.id), 'Delivery resumed.')">Resume</VBtn>
            <VBtn v-if="canRetry(detail)" variant="tonal" @click="act(() => retryDelivery(detail.id), 'Sent back to the driver pool.')">Send out again</VBtn>
          </div>

          <div class="text-subtitle-2 mb-1">History</div>
          <div v-for="e in detail.events" :key="e.id" class="text-body-2 mb-1">
            <span class="text-medium-emphasis">{{ e.created_at }}</span> · {{ e.status }} · {{ e.note }}<span v-if="e.actor"> ({{ e.actor }})</span>
          </div>
        </VCardText>
        <VCardActions><VSpacer /><VBtn variant="text" @click="detail = null">Close</VBtn></VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
