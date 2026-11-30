<script lang="ts" setup>
import { useRoute } from 'vue-router'
import * as api from '@/modules/hrms/api/hrms.api.ts'

const route = useRoute()
const id = Number(route.params.id)
const loading = ref(false)
const error = ref<string | null>(null)
const p = ref<any>(null)
const tab = ref('overview')

const e = computed(() => p.value?.employee ?? {})
const sensitive = computed(() => !!p.value?.can_see_sensitive)
const dateOnly = (v: any) => (v ? String(v).slice(0, 10) : '—')
const val = (v: any) => (v === null || v === undefined || v === '' ? '—' : v)
const money = (v: any) => `₹${Number(v ?? 0).toFixed(2)}`
const hm = (m: any) => `${Math.floor(Number(m ?? 0) / 60)}h ${Number(m ?? 0) % 60}m`
const days = ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']

async function load() {
  loading.value = true
  error.value = null
  try {
    p.value = (await api.employeeProfile(id)).data.body
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Could not load the employee.'
  } finally {
    loading.value = false
  }
}

const attendanceHeaders = [
  { title: 'Date', key: 'work_date' }, { title: 'In', key: 'clock_in_at' }, { title: 'Out', key: 'clock_out_at' },
  { title: 'Worked', key: 'worked_minutes' }, { title: 'Overtime', key: 'overtime_minutes' }, { title: 'Source', key: 'source' },
]
const leaveHeaders = [
  { title: 'Type', key: 'leave_type' }, { title: 'From', key: 'start_date' }, { title: 'To', key: 'end_date' },
  { title: 'Days', key: 'days' }, { title: 'Status', key: 'status' },
]
const balanceHeaders = [
  { title: 'Leave type', key: 'leave_type' }, { title: 'Quota', key: 'quota' }, { title: 'Used', key: 'used' },
  { title: 'Pending', key: 'pending' }, { title: 'Remaining', key: 'remaining' },
]
const payslipHeaders = [
  { title: 'Month', key: 'period_month' }, { title: 'Present', key: 'present_days' }, { title: 'Paid leave', key: 'paid_leave_days' },
  { title: 'Gross', key: 'gross' }, { title: 'Advance', key: 'advance_deduction' }, { title: 'Net', key: 'net' }, { title: 'Run', key: 'run_status' },
  { title: '', key: 'actions', sortable: false },
]

// Downloads the server-generated payslip PDF through the API client, so the session and auth headers apply.
async function downloadPayslip(item: any) {
  try {
    const { data } = await api.payslipPdf(item.payslip_id)
    const url = URL.createObjectURL(new Blob([data], { type: 'application/pdf' }))
    const a = document.createElement('a')
    a.href = url
    a.download = `payslip-${p.value?.employee?.employee_code ?? 'employee'}-${String(item.period_month).slice(0, 7)}.pdf`
    a.click()
    URL.revokeObjectURL(url)
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not download payslip.'
  }
}

onMounted(load)
</script>

<template>
  <div>
    <div class="d-flex align-center mb-4 ga-3">
      <VBtn variant="text" prepend-icon="tabler-arrow-left" :to="{ name: 'admin.hrms.employees' }">Employees</VBtn>
      <div v-if="p">
        <h2 class="text-h5">{{ e.name }}</h2>
        <div class="text-medium-emphasis">{{ e.employee_code }} · {{ val(e.position) }} · {{ val(e.department) }}</div>
      </div>
      <VSpacer />
      <VBtn color="primary" variant="tonal" prepend-icon="tabler-pencil" :to="{ name: 'admin.hrms.employee-edit', params: { id } }">Edit</VBtn>
    </div>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VProgressLinear v-if="loading" indeterminate />

    <template v-if="p">
      <VTabs v-model="tab" class="mb-4">
        <VTab value="overview">Overview</VTab>
        <VTab value="attendance">Attendance</VTab>
        <VTab value="leave">Leave</VTab>
        <VTab value="shifts">Shifts</VTab>
        <VTab v-if="sensitive" value="salary">Salary</VTab>
        <VTab v-if="sensitive" value="payslips">Payslips</VTab>
      </VTabs>

      <VRow v-if="tab === 'overview'">
        <VCol cols="12" md="6">
          <VCard class="mb-4">
            <VCardTitle>Personal</VCardTitle>
            <VCardText>
              <div>Gender: {{ val(e.gender) }}</div>
              <div>Marital status: {{ val(e.marital_status) }}</div>
              <div>Date of birth: {{ dateOnly(e.date_of_birth) }}</div>
              <div v-if="sensitive">ID number: {{ val(e.id_number) }}</div>
            </VCardText>
          </VCard>
          <VCard>
            <VCardTitle>Contact and address</VCardTitle>
            <VCardText>
              <div>Email: {{ val(e.email) }}</div>
              <div>Phone: {{ val(e.phone) }}</div>
              <div>Emergency contact: {{ val(e.emergency_contact) }}</div>
              <div class="mt-2">Present address: {{ val(e.present_address) }}</div>
              <div>Permanent address: {{ val(e.permanent_address) }}</div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="12" md="6">
          <VCard class="mb-4">
            <VCardTitle>Employment</VCardTitle>
            <VCardText>
              <div>Hire date: {{ dateOnly(e.joined_on) }}</div>
              <div>Termination date: {{ dateOnly(e.termination_date) }}</div>
              <div v-if="e.termination_reason">Reason for termination: {{ e.termination_reason }}</div>
              <div>Manager: {{ val(e.manager_name) }}</div>
              <div>Status: {{ String(e.status).replace('_', ' ') }}</div>
            </VCardText>
          </VCard>
          <VCard v-if="sensitive">
            <VCardTitle>Bank</VCardTitle>
            <VCardText>
              <div>Bank: {{ val(e.bank_name) }}</div>
              <div>Branch: {{ val(e.bank_branch) }}</div>
              <div>Account name: {{ val(e.bank_account_name) }}</div>
              <div>IFSC: {{ val(e.bank_ifsc) }}</div>
              <div>City / State: {{ val(e.bank_city) }} / {{ val(e.bank_state) }}</div>
              <div>Branch address: {{ val(e.bank_address) }}</div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol v-if="e.notes" cols="12">
          <VCard><VCardTitle>Notes</VCardTitle><VCardText>{{ e.notes }}</VCardText></VCard>
        </VCol>
      </VRow>

      <VCard v-if="tab === 'attendance'">
        <p class="pa-4 text-medium-emphasis">Last 31 days.</p>
        <VDataTable :headers="attendanceHeaders" :items="p.attendance" density="compact">
          <template #item.clock_in_at="{ item }">{{ val(item.clock_in_at) }}</template>
          <template #item.clock_out_at="{ item }">{{ val(item.clock_out_at) }}</template>
          <template #item.worked_minutes="{ item }">{{ hm(item.worked_minutes) }}</template>
          <template #item.overtime_minutes="{ item }">{{ hm(item.overtime_minutes) }}</template>
        </VDataTable>
      </VCard>

      <template v-if="tab === 'leave'">
        <VCard class="mb-4">
          <VCardTitle>Leave balances ({{ new Date().getFullYear() }})</VCardTitle>
          <VDataTable :headers="balanceHeaders" :items="p.leave_balances" density="compact">
            <template #no-data>No leave types with a yearly quota.</template>
          </VDataTable>
        </VCard>
        <VCard>
          <VCardTitle>Leave requests</VCardTitle>
          <VDataTable :headers="leaveHeaders" :items="p.leave" density="compact" />
        </VCard>
      </template>

      <VCard v-if="tab === 'shifts'">
        <VTable density="compact">
          <thead><tr><th>Shift</th><th>From</th><th>To</th><th>Working days</th></tr></thead>
          <tbody>
            <tr v-for="s in p.shifts" :key="s.id">
              <td>{{ s.shift }}</td>
              <td>{{ dateOnly(s.effective_from) }}</td>
              <td>{{ s.effective_to ? dateOnly(s.effective_to) : 'open' }}</td>
              <td>{{ s.working_days.map((d: number) => days[d]).join(', ') }}</td>
            </tr>
            <tr v-if="!p.shifts.length"><td colspan="4" class="text-medium-emphasis">No shift assignments. Add them on the edit page.</td></tr>
          </tbody>
        </VTable>
      </VCard>

      <VCard v-if="tab === 'salary' && sensitive">
        <VTable density="compact">
          <thead><tr><th>Effective from</th><th class="text-end">Monthly salary</th><th class="text-end">Overtime rate / hour</th></tr></thead>
          <tbody>
            <tr v-for="s in p.salary" :key="s.id">
              <td>{{ dateOnly(s.effective_from) }}</td>
              <td class="text-end">{{ money(s.monthly_salary) }}</td>
              <td class="text-end">{{ money(s.overtime_hourly_rate) }}</td>
            </tr>
            <tr v-if="!p.salary.length"><td colspan="3" class="text-medium-emphasis">No salary on record. Add it on the Payroll page.</td></tr>
          </tbody>
        </VTable>
      </VCard>

      <VCard v-if="tab === 'payslips' && sensitive">
        <VDataTable :headers="payslipHeaders" :items="p.payslips" density="compact">
          <template #item.gross="{ item }">{{ money(item.gross) }}</template>
          <template #item.advance_deduction="{ item }">{{ money(item.advance_deduction) }}</template>
          <template #item.net="{ item }">{{ money(item.net) }}</template>
          <template #item.period_month="{ item }">{{ String(item.period_month).slice(0, 7) }}</template>
          <template #item.actions="{ item }">
            <VBtn size="small" variant="tonal" color="success" prepend-icon="tabler-download" @click="downloadPayslip(item)">PDF</VBtn>
          </template>
        </VDataTable>
      </VCard>
    </template>
  </div>
</template>
