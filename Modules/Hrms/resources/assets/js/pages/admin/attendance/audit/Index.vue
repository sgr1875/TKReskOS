<script lang="ts" setup>
import * as api from '@/modules/hrms/api/hrms.api.ts'

const loading = ref(false)
const error = ref<string | null>(null)
const rows = ref<any[]>([])

const headers = [
  { title: 'When', key: 'created_at' },
  { title: 'Action', key: 'action' },
  { title: 'Change', key: 'summary' },
  { title: 'User', key: 'user_id' },
]

async function load() {
  loading.value = true
  error.value = null
  try {
    rows.value = (await api.auditLogs(200)).data.body
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not load the audit log.'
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
        Audit logs
        <VSpacer />
        <VBtn variant="tonal" :loading="loading" @click="load">Refresh</VBtn>
      </VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis">Who changed employees, leave and overtime decisions, manual attendance, policy and geofences, and when. Newest first.</p>
      </VCardText>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>

    <VCard>
      <VDataTable :headers="headers" :items="rows" :loading="loading" item-value="id" density="compact">
        <template #item.created_at="{ item }">{{ String(item.created_at).slice(0, 16) }}</template>
        <template #item.user_id="{ item }">{{ item.user_id ?? 'system' }}</template>
        <template #no-data>No changes recorded yet.</template>
      </VDataTable>
    </VCard>
  </div>
</template>
