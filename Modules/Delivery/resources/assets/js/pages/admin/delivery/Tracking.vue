<script lang="ts" setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useToast } from 'vue-toastification'
import { getDeliveryTracking, getFirstBranchId } from '@/modules/delivery/api/delivery.api.ts'

const toast = useToast()
const branchId = ref(0)
const drivers = ref<any[]>([])
let timer: ReturnType<typeof setInterval> | null = null

async function load() {
  if (!branchId.value) return
  try {
    drivers.value = await getDeliveryTracking(branchId.value)
  } catch {
    toast.error('Could not load driver locations.')
  }
}

const ago = (iso: string | null) => {
  if (!iso) return 'never'
  const mins = Math.round((Date.now() - new Date(iso).getTime()) / 60000)
  return mins < 1 ? 'just now' : `${mins} min ago`
}

onMounted(async () => {
  branchId.value = await getFirstBranchId()
  await load()
  timer = setInterval(load, 30000)
})
onBeforeUnmount(() => { if (timer) clearInterval(timer) })
</script>

<template>
  <div>
    <div class="d-flex align-center justify-space-between mb-4">
      <h4 class="text-h4">Driver tracking</h4>
      <VBtn variant="tonal" @click="load">Refresh</VBtn>
    </div>
    <p class="text-body-2 text-medium-emphasis mb-3">
      Last position each driver's app reported. Updates every 30 seconds. Only the latest position is kept, not a route history.
    </p>
    <VCard>
      <VDataTable
        :headers="[
          { title: 'Driver', key: 'name' },
          { title: 'Status', key: 'is_online' },
          { title: 'Last position', key: 'location_at' },
          { title: 'Carrying', key: 'deliveries', sortable: false },
          { title: 'Map', key: 'map_url', sortable: false },
        ]"
        :items="drivers"
        item-value="rider_id"
        density="comfortable"
      >
        <template #item.is_online="{ item }">
          <VChip size="small" :color="item.is_online ? 'success' : 'default'">{{ item.is_online ? 'Online' : 'Offline' }}</VChip>
        </template>
        <template #item.location_at="{ item }">
          <span :class="item.location_fresh ? '' : 'text-warning'">{{ ago(item.location_at) }}</span>
        </template>
        <template #item.deliveries="{ item }">
          <span v-if="!item.deliveries.length" class="text-medium-emphasis">nothing</span>
          <span v-for="d in item.deliveries" :key="d.id" class="d-block text-body-2">#{{ d.order_id }} · {{ d.status === 'picked_up' ? 'on the way' : 'assigned' }}</span>
        </template>
        <template #item.map_url="{ item }">
          <a v-if="item.map_url" :href="item.map_url" target="_blank" rel="noopener">Open map</a>
          <span v-else class="text-medium-emphasis">no position</span>
        </template>
        <template #no-data><div class="pa-4 text-medium-emphasis">No approved drivers yet.</div></template>
      </VDataTable>
    </VCard>
  </div>
</template>
