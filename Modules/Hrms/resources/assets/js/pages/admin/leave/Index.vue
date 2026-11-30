<script lang="ts" setup>
import * as api from '@/modules/hrms/api/hrms.api.ts'

const error = ref<string | null>(null)
const info = ref<string | null>(null)
const employees = ref<any[]>([])
const leaveTypes = ref<any[]>([])
const requests = ref<any[]>([])
const form = reactive({ employee_id: null as number | null, leave_type_id: null as number | null, start_date: '', end_date: '', reason: '' })
const typeForm = reactive({ name: '', is_paid: true, annual_quota_days: 0 })

const employeeItems = computed(() => employees.value.map((e: any) => ({ title: `${e.name} (${e.employee_code})`, value: e.id })))
const typeItems = computed(() => leaveTypes.value.map((t: any) => ({ title: t.name, value: t.id })))
const statusColor: Record<string, string> = { pending: 'warning', approved: 'success', rejected: 'error', cancelled: 'default' }

function message(e: any, fallback: string) {
  const d = e?.response?.data
  if (d?.errors) return Object.values(d.errors).flat().join(' ')

  return d?.message || fallback
}

async function load() {
  error.value = null
  try {
    const [emp, types, reqs] = await Promise.all([api.employees(), api.leaveTypes(), api.leaveRequests()])
    employees.value = emp.data.body
    leaveTypes.value = types.data.body
    requests.value = reqs.data.body
  } catch (e: any) {
    error.value = message(e, 'Could not load leave.')
  }
}

async function addType() {
  try {
    await api.saveLeaveType(null, { ...typeForm })
    info.value = `Added leave type ${typeForm.name}.`
    typeForm.name = ''
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not add the leave type.')
  }
}

async function submit() {
  try {
    await api.requestLeave({ ...form, employee_id: form.employee_id, leave_type_id: form.leave_type_id })
    info.value = 'Leave requested.'
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not request leave.')
  }
}

async function decide(id: number, decision: 'approve' | 'reject') {
  try {
    await api.decideLeave(id, decision)
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not record the decision.')
  }
}

async function cancel(id: number) {
  try {
    await api.cancelLeave(id)
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not cancel.')
  }
}

const headers = [
  { title: 'Employee', key: 'employee' },
  { title: 'Type', key: 'leave_type' },
  { title: 'From', key: 'start_date' },
  { title: 'To', key: 'end_date' },
  { title: 'Days', key: 'days' },
  { title: 'Status', key: 'status' },
  { title: '', key: 'actions', sortable: false },
]

const balanceYear = ref(new Date().getFullYear())
const balances = ref<any[]>([])
const balanceHeaders = [
  { title: 'Employee', key: 'employee' },
  { title: 'Leave type', key: 'leave_type' },
  { title: 'Quota', key: 'quota' },
  { title: 'Used', key: 'used' },
  { title: 'Pending', key: 'pending' },
  { title: 'Remaining', key: 'remaining' },
]
async function loadBalances() {
  try {
    balances.value = (await api.leaveBalances(balanceYear.value)).data.body
  } catch (e: any) {
    error.value = message(e, 'Could not load leave balances.')
  }
}

onMounted(() => { load(); loadBalances() })
</script>

<template>
  <div>
    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VAlert v-if="info" class="mb-4" closable type="success" variant="tonal" @click:close="info = null">{{ info }}</VAlert>

    <VRow>
      <VCol cols="12" md="4">
        <VCard class="mb-4">
          <VCardTitle>Leave types</VCardTitle>
          <VCardText>
            <VTextField v-model="typeForm.name" label="Name (e.g. Casual, Sick)" />
            <VCheckbox v-model="typeForm.is_paid" label="Paid" />
            <VTextField v-model.number="typeForm.annual_quota_days" label="Yearly quota in days (0 = no limit)" type="number" />
            <VBtn color="primary" block :disabled="!typeForm.name" @click="addType">Add leave type</VBtn>
          </VCardText>
        </VCard>
        <VCard>
          <VCardTitle>Request leave</VCardTitle>
          <VCardText>
            <VSelect v-model="form.employee_id" :items="employeeItems" label="Employee" />
            <VSelect v-model="form.leave_type_id" :items="typeItems" label="Leave type" />
            <VTextField v-model="form.start_date" label="From" type="date" />
            <VTextField v-model="form.end_date" label="To" type="date" />
            <VTextField v-model="form.reason" label="Reason" />
            <VBtn color="primary" block :disabled="!form.employee_id || !form.leave_type_id" @click="submit">Submit</VBtn>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" md="8">
        <VCard>
          <VCardTitle>Requests</VCardTitle>
          <VDataTable :headers="headers" :items="requests" item-value="id" density="compact">
            <template #item.status="{ item }">
              <VChip size="small" variant="tonal" :color="statusColor[item.status]">{{ item.status }}</VChip>
            </template>
            <template #item.actions="{ item }">
              <template v-if="item.status === 'pending'">
                <VBtn size="small" variant="text" color="success" @click="decide(item.id, 'approve')">Approve</VBtn>
                <VBtn size="small" variant="text" color="error" @click="decide(item.id, 'reject')">Reject</VBtn>
                <VBtn size="small" variant="text" @click="cancel(item.id)">Cancel</VBtn>
              </template>
            </template>
          </VDataTable>
        </VCard>
      </VCol>
    </VRow>
    <VCard class="mt-4">
      <VCardTitle class="d-flex align-center ga-3">
        Leave balances
        <VSpacer />
        <VTextField v-model.number="balanceYear" density="compact" hide-details type="number" label="Year" style="max-width: 130px" @change="loadBalances" />
      </VCardTitle>
      <VDataTable :headers="balanceHeaders" :items="balances" density="compact" item-value="employee_code">
        <template #item.remaining="{ item }">
          <strong :class="item.remaining < 0 ? 'text-error' : ''">{{ item.remaining }}</strong>
        </template>
      </VDataTable>
    </VCard>
  </div>
</template>
