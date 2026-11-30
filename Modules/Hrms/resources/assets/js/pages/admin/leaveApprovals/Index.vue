<script lang="ts" setup>
import * as api from '@/modules/hrms/api/hrms.api.ts'

const loading = ref(false)
const error = ref<string | null>(null)
const info = ref<string | null>(null)
const rows = ref<any[]>([])
const busy = ref<number | null>(null)

const pending = computed(() => rows.value.filter((r: any) => r.status === 'pending'))

function message(e: any, fallback: string) {
  const d = e?.response?.data

  return d?.message || fallback
}

async function load() {
  loading.value = true
  error.value = null
  try {
    rows.value = (await api.leaveRequests()).data.body
  } catch (e: any) {
    error.value = message(e, 'Could not load leave requests.')
  } finally {
    loading.value = false
  }
}

async function decide(row: any, decision: 'approve' | 'reject') {
  busy.value = row.id
  error.value = null
  try {
    await api.decideLeave(row.id, decision)
    info.value = `${decision === 'approve' ? 'Approved' : 'Rejected'} ${row.employee}'s ${row.leave_type} leave.`
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not record the decision.')
  } finally {
    busy.value = null
  }
}

const headers = [
  { title: 'Employee', key: 'employee' },
  { title: 'Leave type', key: 'leave_type' },
  { title: 'From', key: 'start_date' },
  { title: 'To', key: 'end_date' },
  { title: 'Days', key: 'days' },
  { title: 'Reason', key: 'reason' },
  { title: '', key: 'actions', sortable: false },
]

onMounted(load)
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardTitle>Leave approvals</VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis">
          {{ pending.length }} request(s) waiting for a decision. Approved leave counts against the balance and is paid if the leave type is paid.
        </p>
      </VCardText>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VAlert v-if="info" class="mb-4" closable type="success" variant="tonal" @click:close="info = null">{{ info }}</VAlert>

    <VCard>
      <VDataTable :headers="headers" :items="pending" :loading="loading" item-value="id" density="compact">
        <template #item.actions="{ item }">
          <VBtn size="small" variant="tonal" color="success" :loading="busy === item.id" @click="decide(item, 'approve')">Approve</VBtn>
          <VBtn size="small" variant="text" color="error" :disabled="busy === item.id" @click="decide(item, 'reject')">Reject</VBtn>
        </template>
        <template #no-data>No pending leave requests.</template>
      </VDataTable>
    </VCard>
  </div>
</template>
