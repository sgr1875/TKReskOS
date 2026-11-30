<script lang="ts" setup>
import * as api from '@/modules/hrms/api/hrms.api.ts'

const loading = ref(false)
const error = ref<string | null>(null)
const rows = ref<any[]>([])

const headers = [
  { title: 'Name', key: 'name' },
  { title: 'Branch', key: 'branch' },
  { title: 'Scope', key: 'scope_type' },
  { title: 'Priority', key: 'priority' },
  { title: 'Radius (m)', key: 'radius_m' },
  { title: 'On violation', key: 'on_violation' },
  { title: 'Active', key: 'is_active' },
  { title: '', key: 'actions', sortable: false },
]

async function load() {
  loading.value = true
  error.value = null
  try {
    rows.value = (await api.geofences()).data.body
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not load geofences.'
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardTitle class="d-flex align-center">
        Geofences
        <VSpacer />
        <VBtn color="primary" prepend-icon="tabler-plus" :to="{ name: 'admin.hrms.geofence-new' }">Add geofence</VBtn>
      </VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis">
          Clock in and out need a location inside an active geofence for that day. A fence set to Reject refuses the punch;
          Flag only lets it through and marks it on Events.
        </p>
      </VCardText>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>

    <VCard>
      <VDataTable :headers="headers" :items="rows" :loading="loading" item-value="id" density="compact">
        <template #item.branch="{ item }">{{ item.branch ?? '—' }}</template>
        <template #item.scope_type="{ item }">{{ item.scope_type === 'branch' ? 'Branch' : 'Global' }}</template>
        <template #item.on_violation="{ item }">{{ item.on_violation === 'reject' ? 'Reject' : 'Flag only' }}</template>
        <template #item.is_active="{ item }">
          <VChip size="small" variant="tonal" :color="item.is_active ? 'success' : 'default'">{{ item.is_active ? 'yes' : 'no' }}</VChip>
        </template>
        <template #item.actions="{ item }">
          <VBtn size="small" variant="text" :to="{ name: 'admin.hrms.geofence-edit', params: { id: item.id } }">Edit</VBtn>
        </template>
        <template #no-data>No geofences yet.</template>
      </VDataTable>
    </VCard>
  </div>
</template>
