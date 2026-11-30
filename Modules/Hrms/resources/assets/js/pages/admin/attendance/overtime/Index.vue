<script lang="ts" setup>
import * as api from '@/modules/hrms/api/hrms.api.ts'

const loading = ref(false)
const error = ref<string | null>(null)
const info = ref<string | null>(null)
const from = ref(new Date().toISOString().slice(0, 8) + '01')
const to = ref(new Date().toISOString().slice(0, 10))
const rows = ref<any[]>([])
const employees = ref<any[]>([])
const dialog = ref(false)
const saving = ref(false)
const busy = ref<number | null>(null)
const form = reactive({ employee_id: null as number | null, work_date: new Date().toISOString().slice(0, 10), minutes: 60, reason: '' })

const headers = [
  { title: 'Date', key: 'work_date' },
  { title: 'Employee', key: 'employee' },
  { title: 'Minutes', key: 'minutes' },
  { title: 'Reason', key: 'reason' },
  { title: 'Status', key: 'status' },
  { title: '', key: 'actions', sortable: false },
]

function message(e: any, fallback: string) {
  const d = e?.response?.data
  if (d?.errors) return Object.values(d.errors).flat().join(' ')

  return d?.message || fallback
}

async function load() {
  loading.value = true
  error.value = null
  try {
    rows.value = (await api.overtimeRequestsList(from.value, to.value)).data.body
  } catch (e: any) {
    error.value = message(e, 'Could not load overtime requests.')
  } finally {
    loading.value = false
  }
}

async function decide(row: any, decision: 'approve' | 'reject') {
  busy.value = row.id
  error.value = null
  try {
    await api.decideOvertime(row.id, decision)
    info.value = `${decision === 'approve' ? 'Approved' : 'Rejected'} overtime for ${row.employee}.`
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not record the decision.')
  } finally {
    busy.value = null
  }
}

async function save() {
  saving.value = true
  error.value = null
  try {
    await api.requestOvertime({ ...form, reason: form.reason || null })
    info.value = 'Overtime request sent for approval.'
    dialog.value = false
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not save the request.')
  } finally {
    saving.value = false
  }
}

function openNew() {
  Object.assign(form, { employee_id: null, work_date: new Date().toISOString().slice(0, 10), minutes: 60, reason: '' })
  dialog.value = true
}

onMounted(async () => {
  employees.value = (await api.employees()).data.body
  await load()
})
</script>

<template>
  <div>
    <div v-if="dialog" class="mb-4">
      <VCard>
        <VCardTitle>Request overtime</VCardTitle>
        <VCardText>
          <VSelect v-model="form.employee_id" :items="employees.map((e: any) => ({ title: `${e.name} (${e.employee_code})`, value: e.id }))" label="Employee" />
          <VTextField v-model="form.work_date" label="Date" type="date" />
          <VTextField v-model.number="form.minutes" label="Minutes" type="number" min="1" max="1440" />
          <VTextField v-model="form.reason" label="Reason" />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="dialog = false">Cancel</VBtn>
          <VBtn color="primary" :loading="saving" :disabled="!form.employee_id || !form.minutes" @click="save">Send</VBtn>
        </VCardActions>
      </VCard>
    </div>
    <VCard class="mb-4">
      <VCardTitle class="d-flex align-center ga-3">
        Overtime requests
        <VSpacer />
        <VTextField v-model="from" density="compact" hide-details type="date" label="From" style="max-width: 170px" />
        <VTextField v-model="to" density="compact" hide-details type="date" label="To" style="max-width: 170px" />
        <VBtn variant="tonal" :loading="loading" @click="load">Show</VBtn>
        <VBtn color="primary" prepend-icon="tabler-plus" @click="openNew">Request overtime</VBtn>
      </VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis">
          Approved overtime is recorded for the record. Payroll still pays overtime from the clock times on the attendance record.
        </p>
      </VCardText>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VAlert v-if="info" class="mb-4" closable type="success" variant="tonal" @click:close="info = null">{{ info }}</VAlert>

    <VCard>
      <VDataTable :headers="headers" :items="rows" :loading="loading" item-value="id" density="compact">
        <template #item.status="{ item }">
          <VChip size="small" variant="tonal" :color="item.status === 'approved' ? 'success' : item.status === 'rejected' ? 'error' : 'warning'">
            {{ item.status }}
          </VChip>
        </template>
        <template #item.actions="{ item }">
          <template v-if="item.status === 'pending'">
            <VBtn size="small" variant="tonal" color="success" :loading="busy === item.id" @click="decide(item, 'approve')">Approve</VBtn>
            <VBtn size="small" variant="text" color="error" :disabled="busy === item.id" @click="decide(item, 'reject')">Reject</VBtn>
          </template>
        </template>
        <template #no-data>No overtime requests in this range.</template>
      </VDataTable>
    </VCard>

  </div>
</template>
