<script lang="ts" setup>
import { onMounted, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import { getDeliveryDashboard, getFirstBranchId } from '@/modules/delivery/api/delivery.api.ts'

const toast = useToast()
const branchId = ref(0)
const date = ref(new Date().toISOString().slice(0, 10))
const data = ref<any>(null)
const loading = ref(false)

const money = (n: unknown) => `Rs ${Number(n || 0).toFixed(2)}`

async function load() {
  if (!branchId.value) return
  loading.value = true
  try {
    data.value = await getDeliveryDashboard(branchId.value, date.value)
  } catch {
    toast.error('Could not load the dashboard.')
  } finally {
    loading.value = false
  }
}

watch(date, load)
onMounted(async () => {
  branchId.value = await getFirstBranchId()
  await load()
})
</script>

<template>
  <div>
    <div class="d-flex align-center justify-space-between mb-4">
      <h4 class="text-h4">Delivery dashboard</h4>
      <div class="d-flex gap-2 align-center">
        <VTextField v-model="date" type="date" density="compact" hide-details style="max-width: 190px" />
        <VBtn variant="tonal" :loading="loading" @click="load">Refresh</VBtn>
      </div>
    </div>

    <template v-if="data">
      <VRow>
        <VCol cols="12" sm="6" md="3"><VCard><VCardText>
          <div class="text-caption">Orders</div><div class="text-h5">{{ data.orders }}</div>
          <div class="text-caption text-medium-emphasis">pending {{ data.by_status.pending }} · on the way {{ data.by_status.picked_up }}</div>
        </VCardText></VCard></VCol>
        <VCol cols="12" sm="6" md="3"><VCard><VCardText>
          <div class="text-caption">Delivered</div><div class="text-h5">{{ data.by_status.delivered }}</div>
          <div class="text-caption text-medium-emphasis">
            <span v-if="data.avg_minutes_to_deliver !== null">avg {{ data.avg_minutes_to_deliver }} min from assignment</span>
            <span v-else>no completed deliveries yet</span>
          </div>
        </VCardText></VCard></VCol>
        <VCol cols="12" sm="6" md="3"><VCard><VCardText>
          <div class="text-caption">Drivers online</div><div class="text-h5">{{ data.drivers_online }} / {{ data.drivers_active }}</div>
          <div class="text-caption text-medium-emphasis">active drivers</div>
        </VCardText></VCard></VCol>
        <VCol cols="12" sm="6" md="3"><VCard><VCardText>
          <div class="text-caption">Needs attention</div><div class="text-h5">{{ data.paused + data.retried }}</div>
          <div class="text-caption text-medium-emphasis">{{ data.paused }} paused · {{ data.retried }} sent out again</div>
        </VCardText></VCard></VCol>
      </VRow>

      <VRow class="mt-1">
        <VCol cols="12" md="4"><VCard><VCardText>
          <div class="text-caption">Delivery fees collected</div><div class="text-h6">{{ money(data.delivery_fees) }}</div>
        </VCardText></VCard></VCol>
        <VCol cols="12" md="4"><VCard><VCardText>
          <div class="text-caption">COD collected today</div><div class="text-h6">{{ money(data.cod_collected) }}</div>
        </VCardText></VCard></VCol>
        <VCol cols="12" md="4"><VCard><VCardText>
          <div class="text-caption">Cash drivers owe (all time)</div><div class="text-h6">{{ money(data.cod_owed_total) }}</div>
          <div class="text-caption text-medium-emphasis">driver earnings today {{ money(data.earnings_today) }}</div>
        </VCardText></VCard></VCol>
      </VRow>
    </template>
    <div v-else class="text-medium-emphasis">Loading…</div>
  </div>
</template>
