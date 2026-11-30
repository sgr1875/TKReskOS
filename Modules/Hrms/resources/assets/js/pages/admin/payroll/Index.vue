<script lang="ts" setup>
import * as api from '@/modules/hrms/api/hrms.api.ts'

const error = ref<string | null>(null)
const info = ref<string | null>(null)
const employees = ref<any[]>([])
const runs = ref<any[]>([])
const slips = ref<any[]>([])
const selectedRun = ref<any>(null)
const month = ref(new Date().toISOString().slice(0, 7))
const salaryForm = reactive({ employee_id: null as number | null, effective_from: new Date().toISOString().slice(0, 10), monthly_salary: 0, overtime_hourly_rate: 0 })
// Overtime rate follows the monthly salary until the user types a rate themselves.
const overtimeEdited = ref(false)
// Same basis as the server: monthly / (26 days x 8 hours).
const OVERTIME_DIVISOR = 26 * 8
const autoOvertimeRate = computed(() => Math.round((Number(salaryForm.monthly_salary) || 0) / OVERTIME_DIVISOR * 100) / 100)
watch(() => salaryForm.monthly_salary, () => {
  if (!overtimeEdited.value) salaryForm.overtime_hourly_rate = autoOvertimeRate.value
})

// Show the selected employee's latest salary (or clear the fields), so one employee's figures never carry over.
async function loadEmployeeSalary(employeeId: number | null) {
  overtimeEdited.value = true // keep the watcher from overwriting the stored rate while we load
  salaryForm.monthly_salary = 0
  salaryForm.overtime_hourly_rate = 0
  if (!employeeId) return
  try {
    const { data } = await api.salaries(employeeId)
    const body = data.body
    const rows: any[] = Array.isArray(body) ? body : (body?.salaries ?? [])
    const latest = [...rows].sort((a, b) => String(b.effective_from).localeCompare(String(a.effective_from)))[0]
    if (latest && salaryForm.employee_id === employeeId) {
      salaryForm.monthly_salary = Number(latest.monthly_salary)
      salaryForm.overtime_hourly_rate = Number(latest.overtime_hourly_rate)
      overtimeEdited.value = Number(latest.overtime_hourly_rate) !== autoOvertimeRate.value
    }
  } catch (e: any) {
    error.value = message(e, 'Could not load salary.')
  }
}
watch(() => salaryForm.employee_id, (id) => loadEmployeeSalary(id))
const advanceForm = reactive({ employee_id: null as number | null, amount: 0, monthly_deduction: 0, given_on: new Date().toISOString().slice(0, 10) })

const employeeItems = computed(() => employees.value.map((e: any) => ({ title: `${e.name} (${e.employee_code})`, value: e.id })))

function message(e: any, fallback: string) {
  const d = e?.response?.data
  if (d?.errors) return Object.values(d.errors).flat().join(' ')

  return d?.message || fallback
}

async function load() {
  error.value = null
  try {
    const [emp, r] = await Promise.all([api.employees(), api.payrollRuns()])
    employees.value = emp.data.body
    runs.value = r.data.body
  } catch (e: any) {
    error.value = message(e, 'Could not load payroll.')
  }
}

async function saveSalary() {
  try {
    await api.addSalary(salaryForm.employee_id!, { effective_from: salaryForm.effective_from, monthly_salary: salaryForm.monthly_salary, overtime_hourly_rate: salaryForm.overtime_hourly_rate })
    info.value = 'Salary saved. It applies from the effective date.'
    await loadEmployeeSalary(salaryForm.employee_id)
  } catch (e: any) {
    error.value = message(e, 'Could not save salary.')
  }
}

async function saveAdvance() {
  try {
    await api.giveAdvance({ ...advanceForm, employee_id: advanceForm.employee_id! })
    info.value = 'Advance recorded.'
  } catch (e: any) {
    error.value = message(e, 'Could not record the advance.')
  }
}

async function calculate() {
  try {
    const res = await api.calculateRun(month.value)
    await load()
    await openRun(res.data.body.run_id)
    info.value = `Calculated ${month.value}. Review, then finalize to lock it.`
  } catch (e: any) {
    error.value = message(e, 'Could not calculate payroll.')
  }
}

async function openRun(runId: number) {
  const run = runs.value.find((r: any) => r.id === runId)
  selectedRun.value = run ?? null
  slips.value = (await api.payslips(runId)).data.body
}

async function finalize() {
  if (!selectedRun.value || !confirm('Finalize this month? It will be locked and advance recoveries will be posted.')) return
  try {
    await api.finalizeRun(selectedRun.value.id)
    info.value = 'Payroll finalized.'
    await load()
    await openRun(selectedRun.value.id)
  } catch (e: any) {
    error.value = message(e, 'Could not finalize.')
  }
}

const headers = [
  { title: 'Employee', key: 'employee' },
  { title: 'Rostered', key: 'rostered_days' },
  { title: 'Present', key: 'present_days' },
  { title: 'Paid leave', key: 'paid_leave_days' },
  { title: 'Absent', key: 'absent_days' },
  { title: 'Base', key: 'base_pay' },
  { title: 'OT min', key: 'overtime_minutes' },
  { title: 'OT pay', key: 'overtime_pay' },
  { title: 'Advance', key: 'advance_deduction' },
  { title: 'Net', key: 'net' },
]

onMounted(load)
</script>

<template>
  <div>
    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VAlert v-if="info" class="mb-4" closable type="success" variant="tonal" @click:close="info = null">{{ info }}</VAlert>

    <VRow>
      <VCol cols="12" md="4">
        <VCard class="mb-4">
          <VCardTitle>Salary</VCardTitle>
          <VCardText>
            <VSelect v-model="salaryForm.employee_id" :items="employeeItems" label="Employee" />
            <VTextField v-model="salaryForm.effective_from" label="Effective from" type="date" />
            <VTextField v-model.number="salaryForm.monthly_salary" label="Monthly salary (₹)" type="number" />
            <VTextField
              v-model.number="salaryForm.overtime_hourly_rate"
              label="Overtime rate per hour (₹)"
              type="number"
              hint="Auto: monthly ÷ (26 days × 8 hours). Type a rate to override."
              persistent-hint
              @update:model-value="overtimeEdited = true"
            />
            <VBtn color="primary" block :disabled="!salaryForm.employee_id" @click="saveSalary">Save salary</VBtn>
          </VCardText>
        </VCard>
        <VCard>
          <VCardTitle>Advance</VCardTitle>
          <VCardText>
            <VSelect v-model="advanceForm.employee_id" :items="employeeItems" label="Employee" />
            <VTextField v-model.number="advanceForm.amount" label="Amount (₹)" type="number" />
            <VTextField v-model.number="advanceForm.monthly_deduction" label="Recover per month (₹)" type="number" />
            <VBtn color="primary" block :disabled="!advanceForm.employee_id" @click="saveAdvance">Record advance</VBtn>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="8">
        <VCard class="mb-4">
          <VCardTitle class="d-flex align-center ga-3">
            Payroll run
            <VSpacer />
            <VTextField v-model="month" density="compact" hide-details type="month" style="max-width: 180px" />
            <VBtn color="primary" @click="calculate">Calculate</VBtn>
          </VCardTitle>
          <VCardText>
            <div class="d-flex flex-wrap ga-2 mb-3">
              <VChip v-for="r in runs" :key="r.id" :color="r.status === 'finalized' ? 'success' : 'warning'" variant="tonal" @click="openRun(r.id)">
                {{ String(r.period_month).slice(0, 7) }} · {{ r.status }} · ₹{{ Number(r.total_net).toFixed(2) }}
              </VChip>
            </div>
            <template v-if="selectedRun">
              <div class="d-flex align-center mb-2">
                <strong>{{ String(selectedRun.period_month).slice(0, 7) }} — {{ selectedRun.status }}</strong>
                <VSpacer />
                <VBtn v-if="selectedRun.status === 'draft'" color="success" @click="finalize">Finalize and lock</VBtn>
              </div>
              <VDataTable :headers="headers" :items="slips" item-value="id" density="compact">
                <template #item.base_pay="{ item }">₹{{ Number(item.base_pay).toFixed(2) }}</template>
                <template #item.overtime_pay="{ item }">₹{{ Number(item.overtime_pay).toFixed(2) }}</template>
                <template #item.advance_deduction="{ item }">₹{{ Number(item.advance_deduction).toFixed(2) }}</template>
                <template #item.net="{ item }"><strong>₹{{ Number(item.net).toFixed(2) }}</strong></template>
              </VDataTable>
              <p class="text-medium-emphasis mt-3">
                Statutory deductions (PF, ESI, professional tax, TDS) are not applied yet; they need a qualified review before activation.
              </p>
            </template>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
