<script lang="ts" setup>
import * as api from '@/modules/hrms/api/hrms.api.ts'

const loading = ref(false)
const error = ref<string | null>(null)
const from = ref(new Date().toISOString().slice(0, 10))
const to = ref(new Date().toISOString().slice(0, 10))
const employeeId = ref<number | null>(null)
const employees = ref<any[]>([])
const rows = ref<any[]>([])

const headers = [
  { title: 'Time', key: 'occurred_at' },
  { title: 'Employee', key: 'employee' },
  { title: 'Punch', key: 'event_type' },
  { title: 'Source', key: 'source' },
  { title: 'Location', key: 'location', sortable: false },
  { title: 'Flag', key: 'flagged', sortable: false },
]

function message(e: any, fallback: string) {
  return e?.response?.data?.message || fallback
}

async function load() {
  loading.value = true
  error.value = null
  try {
    rows.value = (await api.attendanceEvents({ from: from.value, to: to.value, employee_id: employeeId.value })).data.body
  } catch (e: any) {
    error.value = message(e, 'Could not load events.')
  } finally {
    loading.value = false
  }
}

onMounted(async () => {
  employees.value = (await api.employees()).data.body
  await load()
})
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardTitle class="d-flex align-center ga-3">
        Attendance events
        <VSpacer />
        <VSelect
          v-model="employeeId"
          :items="[{ title: 'All employees', value: null }, ...employees.map((e: any) => ({ title: e.name, value: e.id }))]"
          density="compact"
          hide-details
          label="Employee"
          style="max-width: 220px"
        />
        <VTextField v-model="from" density="compact" hide-details type="date" label="From" style="max-width: 170px" />
        <VTextField v-model="to" density="compact" hide-details type="date" label="To" style="max-width: 170px" />
        <VBtn variant="tonal" :loading="loading" @click="load">Show</VBtn>
      </VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis">Every clock punch and manual entry, newest first. Location is shown for punches made from a phone.</p>
      </VCardText>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>

    <VCard>
      <VDataTable :headers="headers" :items="rows" :loading="loading" item-value="id" density="compact">
        <template #item.occurred_at="{ item }">{{ String(item.occurred_at).slice(0, 16) }}</template>
        <template #item.event_type="{ item }">{{ item.event_type === 'in' ? 'Clock in' : 'Clock out' }}</template>
        <template #item.location="{ item }">
          <span v-if="item.latitude !== null">{{ Number(item.latitude).toFixed(4) }}, {{ Number(item.longitude).toFixed(4) }} · {{ item.distance_m ?? '—' }} m from site{{ item.accuracy_m ? ` · GPS ±${item.accuracy_m} m` : '' }}</span>
          <span v-else class="text-medium-emphasis">—</span>
        </template>
        <template #item.flagged="{ item }">
          <VChip v-if="item.flagged" size="small" color="warning" variant="tonal">flagged</VChip>
        </template>
        <template #no-data>No events in this range.</template>
      </VDataTable>
    </VCard>
  </div>
</template>
