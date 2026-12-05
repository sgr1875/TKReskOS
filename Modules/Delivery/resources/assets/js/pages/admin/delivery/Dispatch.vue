<script lang="ts" setup>
import { nextTick, onBeforeUnmount, onMounted, ref, computed } from 'vue'
import { useToast } from 'vue-toastification'
import { assignDelivery, getFirstBranchId, listDeliveries, listRiders, setDeliveryStatus } from '@/modules/delivery/api/delivery.api.ts'

const toast = useToast()
const branchId = ref(0)
const rows = ref<any[]>([])
const riders = ref<any[]>([])
const selectedRider = ref<Record<number, number | null>>({})
const loading = ref(false)
let timer: ReturnType<typeof setInterval> | null = null

const today = () => new Date().toISOString().slice(0, 10)
const money = (n: unknown) => `Rs ${Number(n || 0).toFixed(2)}`

const columns = computed(() => [
  { key: 'pending', title: 'Waiting for a driver', items: rows.value.filter(d => d.status === 'pending') },
  { key: 'assigned', title: 'Assigned', items: rows.value.filter(d => d.status === 'assigned') },
  { key: 'picked_up', title: 'On the way', items: rows.value.filter(d => d.status === 'picked_up') },
  { key: 'delivered', title: 'Delivered today', items: rows.value.filter(d => d.status === 'delivered') },
])

async function load() {
  if (!branchId.value) return
  loading.value = true
  try {
    const [deliveries, drivers] = await Promise.all([listDeliveries(branchId.value, today()), listRiders(branchId.value)])
    rows.value = deliveries
    riders.value = drivers.filter((r: any) => r.is_active)
  } catch {
    toast.error('Could not load deliveries.')
  } finally {
    loading.value = false
  }
}

async function assign(d: any) {
  const riderId = selectedRider.value[d.id]
  if (!riderId) return toast.error('Choose a driver first.')
  try {
    await assignDelivery(d.id, riderId)
    toast.success('Driver assigned.')
    load()
  } catch (e: any) {
    toast.error(e?.response?.data?.message || 'Could not assign.')
  }
}

async function move(d: any, status: string) {
  if (status === 'cancelled' && !window.confirm('Cancel this delivery?')) return
  const body: Record<string, unknown> = { status }
  if (status === 'delivered' && d.is_cod) {
    const amount = window.prompt('Cash collected from the customer (Rs):', String(Number(d.order_total) + Number(d.delivery_fee)))
    if (amount === null) return
    body.cod_collected = Number(amount)
  }
  try {
    await setDeliveryStatus(d.id, body)
    toast.success('Updated.')
    load()
  } catch (e: any) {
    toast.error(e?.response?.data?.message || 'Could not update.')
  }
}

// Deep link from the WhatsApp decline alert: /admin/delivery/dispatch?delivery=ID
const highlightId = ref<number | null>(null)

onMounted(async () => {
  branchId.value = await getFirstBranchId()
  await load()
  const wanted = Number(new URLSearchParams(window.location.search).get('delivery'))
  if (wanted) {
    highlightId.value = wanted
    await nextTick()
    document.getElementById(`delivery-${wanted}`)?.scrollIntoView({ behavior: 'smooth', block: 'center' })
  }
  timer = setInterval(load, 20000)
})
onBeforeUnmount(() => { if (timer) clearInterval(timer) })
</script>

<template>
  <div>
    <div class="d-flex align-center justify-space-between mb-4">
      <h4 class="text-h4">Dispatch</h4>
      <VBtn variant="tonal" :loading="loading" @click="load">Refresh</VBtn>
    </div>

    <VRow>
      <VCol v-for="col in columns" :key="col.key" cols="12" md="6" xl="3">
        <VCard>
          <VCardTitle class="d-flex justify-space-between">
            <span>{{ col.title }}</span>
            <VChip size="small" color="primary">{{ col.items.length }}</VChip>
          </VCardTitle>
          <VCardText>
            <div v-if="!col.items.length" class="text-medium-emphasis">Nothing here</div>

            <VCard v-for="d in col.items" :key="d.id" :id="`delivery-${d.id}`" variant="outlined" class="mb-3" :color="highlightId === d.id ? 'primary' : undefined">
              <VCardText>
                <div class="d-flex justify-space-between align-center mb-1">
                  <strong>#{{ d.order_id }} · {{ d.customer_name || 'Customer' }}</strong>
                  <VChip size="small" :color="d.is_cod ? 'warning' : 'success'">
                    {{ d.is_cod ? `COD ${money(Number(d.order_total) + Number(d.delivery_fee))}` : 'Prepaid' }}
                  </VChip>
                </div>
                <div class="text-body-2">{{ d.customer_phone }}</div>
                <div class="text-body-2">{{ d.address }}<span v-if="d.landmark"> · {{ d.landmark }}</span></div>
                <div class="text-caption text-medium-emphasis">{{ d.source }} · fee {{ money(d.delivery_fee) }}<span v-if="d.rider"> · {{ d.rider.name }}</span></div>

                <div v-if="d.status === 'pending'" class="mt-3">
                  <VSelect
                    v-model="selectedRider[d.id]"
                    :items="riders"
                    item-title="name"
                    item-value="id"
                    label="Driver"
                    density="compact"
                    hide-details
                  />
                  <div class="d-flex gap-2 mt-2">
                    <VBtn size="small" color="primary" @click="assign(d)">Assign driver</VBtn>
                    <VBtn size="small" variant="text" color="error" @click="move(d, 'cancelled')">Cancel</VBtn>
                  </div>
                </div>
                <div v-else-if="d.status === 'assigned'" class="d-flex gap-2 mt-3">
                  <VBtn size="small" color="primary" @click="move(d, 'picked_up')">Picked up</VBtn>
                  <VBtn size="small" variant="text" color="error" @click="move(d, 'cancelled')">Cancel</VBtn>
                </div>
                <div v-else-if="d.status === 'picked_up'" class="mt-3">
                  <VBtn size="small" color="success" @click="move(d, 'delivered')">Delivered</VBtn>
                </div>
              </VCardText>
            </VCard>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
