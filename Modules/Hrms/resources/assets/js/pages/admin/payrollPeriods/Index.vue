<script lang="ts" setup>
import * as api from '@/modules/hrms/api/hrms.api.ts'

const loading = ref(false)
const error = ref<string | null>(null)
const runs = ref<any[]>([])

function message(e: any, fallback: string) {
  return e?.response?.data?.message || fallback
}

async function load() {
  loading.value = true
  error.value = null
  try {
    runs.value = (await api.payrollRuns()).data.body
  } catch (e: any) {
    error.value = message(e, 'Could not load payroll periods.')
  } finally {
    loading.value = false
  }
}

const headers = [
  { title: 'Period', key: 'period_month' },
  { title: 'Status', key: 'status' },
  { title: 'Total net', key: 'total_net', align: 'end' as const },
  { title: 'Finalized at', key: 'finalized_at' },
  { title: '', key: 'actions', sortable: false },
]

onMounted(load)
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardTitle>Payroll periods</VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis">
          One period per month. A draft can be recalculated; a finalized period is locked and posts to Accounts.
          Open Payroll to calculate or finalize a period.
        </p>
      </VCardText>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>

    <VCard>
      <VDataTable :headers="headers" :items="runs" :loading="loading" item-value="id" density="compact">
        <template #item.period_month="{ item }">{{ String(item.period_month).slice(0, 7) }}</template>
        <template #item.status="{ item }">
          <VChip size="small" variant="tonal" :color="item.status === 'finalized' ? 'success' : 'warning'">{{ item.status }}</VChip>
        </template>
        <template #item.total_net="{ item }">₹{{ Number(item.total_net).toFixed(2) }}</template>
        <template #item.finalized_at="{ item }">{{ item.finalized_at ? String(item.finalized_at).slice(0, 16) : '—' }}</template>
        <template #item.actions>
          <VBtn size="small" variant="text" :to="{ name: 'admin.hrms.payroll' }">Open</VBtn>
        </template>
        <template #no-data>No payroll periods yet.</template>
      </VDataTable>
    </VCard>
  </div>
</template>
