<script lang="ts" setup>
import * as api from '@/modules/hrms/api/hrms.api.ts'
import WorkforceInsights from '@/modules/hrms/components/WorkforceInsights.vue'

const loading = ref(false)
const error = ref<string | null>(null)
const stats = ref<any>(null)

// All payroll runs, for switching the month. Empty when the user lacks the payroll view permission.
const runs = ref<any[]>([])
const selectedRunId = ref<number | null>(null)
const monthPickerOpen = ref(false)

// Drill-down: every employee on the selected run with their salary figures.
const runOpen = ref(false)
const runLoading = ref(false)
const runError = ref<string | null>(null)
const runSlips = ref<any[]>([])

const selectedRun = computed(() => runs.value.find((r: any) => Number(r.id) === Number(selectedRunId.value)) ?? null)

async function load() {
  loading.value = true
  error.value = null
  try {
    stats.value = (await api.dashboard()).data.body
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not load the dashboard.'
  } finally {
    loading.value = false
  }
  try {
    runs.value = (await api.payrollRuns()).data.body ?? []
  } catch {
    runs.value = []
  }
  if (!runs.value.length && stats.value?.last_payroll) {
    // Fall back to the dashboard's latest run when the runs list is not visible.
    runs.value = [{ id: stats.value.last_payroll.id, period_month: `${stats.value.last_payroll.month}-01`, status: stats.value.last_payroll.status, total_net: stats.value.last_payroll.total_net }]
  }
  selectedRunId.value = stats.value?.last_payroll?.id ?? runs.value[0]?.id ?? null
}

const monthLabel = (r: any) => (r ? String(r.period_month).slice(0, 7) : '-')

async function loadSlips() {
  if (!selectedRunId.value) return
  runLoading.value = true
  runError.value = null
  try {
    runSlips.value = (await api.payslips(selectedRunId.value)).data.body ?? []
  } catch (e: any) {
    runSlips.value = []
    runError.value = e?.response?.data?.message || 'Could not load the payroll run.'
  } finally {
    runLoading.value = false
  }
}

async function toggleRun() {
  if (runOpen.value) {
    runOpen.value = false
    return
  }
  if (!selectedRunId.value) return
  runOpen.value = true
  await loadSlips()
}

// Choosing a month updates the amount, and reloads the employee list if it is open.
async function selectRun(id: number) {
  selectedRunId.value = Number(id)
  monthPickerOpen.value = false
  if (runOpen.value) await loadSlips()
}

const money = (v: any) => `₹${Number(v ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`

const runTotals = computed(() => runSlips.value.reduce((t, s) => ({
  salary: t.salary + Number(s.monthly_salary ?? 0),
  gross: t.gross + Number(s.gross ?? 0),
  advance: t.advance + Number(s.advance_deduction ?? 0),
  net: t.net + Number(s.net ?? 0),
}), { salary: 0, gross: 0, advance: 0, net: 0 }))

const runHeaders = [
  { title: 'Employee', key: 'employee' },
  { title: 'Code', key: 'employee_code' },
  { title: 'Monthly salary', key: 'monthly_salary', align: 'end' as const },
  { title: 'Present', key: 'present_days', align: 'end' as const },
  { title: 'Paid leave', key: 'paid_leave_days', align: 'end' as const },
  { title: 'Overtime pay', key: 'overtime_pay', align: 'end' as const },
  { title: 'Gross', key: 'gross', align: 'end' as const },
  { title: 'Advance', key: 'advance_deduction', align: 'end' as const },
  { title: 'Net', key: 'net', align: 'end' as const },
]

const kpis = computed(() => (stats.value ? [
  { label: 'Active employees', value: stats.value.active_employees, icon: 'tabler-users-group', tone: 'green', to: 'admin.hrms.employees' },
  { label: 'Clocked in now', value: stats.value.clocked_in_now, icon: 'tabler-clock', tone: 'saffron' },
  { label: 'Rostered today', value: stats.value.rostered_today, icon: 'tabler-clipboard-check', tone: 'green' },
  { label: 'Leave requests pending', value: stats.value.leave_pending, icon: 'tabler-calendar-event', tone: 'saffron' },
  { label: 'Holidays this year', value: stats.value.holidays_this_year, icon: 'tabler-calendar-check', tone: 'green' },
] : []))

const todayLabel = new Date().toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' })
  .replace(/ /g, ' / ')

onMounted(load)
</script>

<template>
  <div class="hr-dash">
    <WorkforceInsights />
    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>

    <!-- Header -->
    <section class="hero mb-5">
      <div class="hero-text">
        <div class="hero-kicker">HR &amp; Payroll</div>
        <h1 class="hero-title">Dashboard</h1>
        <div class="hero-sub">{{ todayLabel }}</div>
      </div>
      <div class="hero-actions">
        <RouterLink class="hero-link" :to="{ name: 'admin.hrms.payroll' }">Open payroll</RouterLink>
      </div>
    </section>

    <VProgressLinear v-if="loading" indeterminate class="mb-4" color="success" />

    <template v-if="stats">
      <!-- KPI row -->
      <VRow dense class="mb-2">
        <VCol v-for="k in kpis" :key="k.label" cols="12" sm="6" md="4" lg="">
          <VCard
            class="kpi"
            :class="[`kpi-${k.tone}`, { 'kpi-link': k.to }]"
            elevation="0"
            :to="k.to ? { name: k.to } : undefined"
          >
            <div class="kpi-icon"><VIcon :icon="k.icon" size="20" /></div>
            <div class="kpi-body">
              <div class="kpi-label">{{ k.label }}</div>
              <div class="kpi-value">{{ k.value }}</div>
            </div>
          </VCard>
        </VCol>
      </VRow>

      <!-- Payroll -->
      <VRow dense>
        <VCol cols="12">
          <VCard class="panel" elevation="0">
            <div class="panel-head">
              <div>
                <div class="panel-title">Payroll run</div>
                <div class="panel-sub">Click the month to change it. Select the amount to see every employee's salary in that run</div>
              </div>
              <VChip v-if="selectedRun" size="small" :color="selectedRun.status === 'finalized' ? 'success' : 'warning'" variant="tonal">
                {{ selectedRun.status }}
              </VChip>
            </div>

            <div v-if="selectedRun" class="run-row">
              <button
                type="button"
                class="run-month run-month-btn"
                :class="{ 'run-month-open': monthPickerOpen }"
                :aria-expanded="monthPickerOpen"
                :disabled="runs.length < 2"
                :title="runs.length < 2 ? 'Only one payroll run exists' : 'Change month'"
                @click="monthPickerOpen = !monthPickerOpen"
              >
                <span class="kpi-label">Month</span>
                <span class="run-month-value">
                  {{ monthLabel(selectedRun) }}
                  <span v-if="runs.length > 1" class="caret">{{ monthPickerOpen ? '▴' : '▾' }}</span>
                </span>
              </button>
              <button
                type="button"
                class="run-amount"
                :class="{ 'run-amount-open': runOpen }"
                :aria-expanded="runOpen"
                @click="toggleRun"
              >
                <span class="kpi-label">Net pay total</span>
                <span class="run-amount-value">{{ money(selectedRun.total_net) }}</span>
                <span class="run-amount-hint">{{ runOpen ? 'Hide employees' : 'View employees' }}</span>
              </button>
            </div>
            <div v-else class="empty">No payroll run yet. Calculate one on the Payroll page.</div>

            <!-- Month picker (inline) -->
            <div v-if="monthPickerOpen && runs.length" class="month-picker">
              <button
                v-for="r in runs"
                :key="r.id"
                type="button"
                class="month-chip"
                :class="{ 'month-chip-active': Number(r.id) === Number(selectedRunId) }"
                :aria-pressed="Number(r.id) === Number(selectedRunId)"
                @click="selectRun(r.id)"
              >
                <span class="month-chip-month">{{ monthLabel(r) }}</span>
                <span class="month-chip-meta">{{ money(r.total_net) }} · {{ r.status }}</span>
              </button>
            </div>

            <!-- Inline drill-down (no dialog) -->
            <div v-if="runOpen" class="run-detail">
              <VAlert v-if="runError" type="error" variant="tonal" density="compact" class="mb-3">{{ runError }}</VAlert>
              <VProgressLinear v-else-if="runLoading" indeterminate color="success" class="mb-3" />
              <template v-else>
                <div class="run-totals">
                  <div><span class="kpi-label">Employees</span><strong>{{ runSlips.length }}</strong></div>
                  <div><span class="kpi-label">Total salary</span><strong>{{ money(runTotals.salary) }}</strong></div>
                  <div><span class="kpi-label">Gross</span><strong>{{ money(runTotals.gross) }}</strong></div>
                  <div><span class="kpi-label">Advance recovered</span><strong>{{ money(runTotals.advance) }}</strong></div>
                  <div><span class="kpi-label">Net pay</span><strong class="net">{{ money(runTotals.net) }}</strong></div>
                </div>
                <VDataTable
                  :headers="runHeaders"
                  :items="runSlips"
                  :items-per-page="-1"
                  density="compact"
                  hover
                  class="run-table"
                >
                  <template #item.employee="{ item }">
                    <span class="emp-name">{{ item.employee }}</span>
                  </template>
                  <template #item.monthly_salary="{ item }">{{ money(item.monthly_salary) }}</template>
                  <template #item.overtime_pay="{ item }">{{ money(item.overtime_pay) }}</template>
                  <template #item.gross="{ item }">{{ money(item.gross) }}</template>
                  <template #item.advance_deduction="{ item }">{{ money(item.advance_deduction) }}</template>
                  <template #item.net="{ item }"><strong>{{ money(item.net) }}</strong></template>
                  <template #no-data>
                    <div class="empty">No payslips in this run.</div>
                  </template>
                </VDataTable>
              </template>
            </div>
          </VCard>
        </VCol>
      </VRow>
    </template>
  </div>
</template>

<style scoped>
.hr-dash {
  --green-900: #075429;
  --green-700: #0E7A3E;
  --green-50: #EEF7F1;
  --saffron: #E8590C;
  --saffron-soft: #FFF1E6;
  --ink: #1B2A20;
  --muted: #5B6B60;
  --line: #DCE9E0;
  color: var(--ink);
}

/* Header */
.hero {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 22px 26px;
  border-radius: 16px;
  color: #fff;
  background: linear-gradient(135deg, var(--green-900) 0%, var(--green-700) 70%, #1FA055 100%);
  box-shadow: 0 10px 28px rgba(7, 84, 41, 0.22);
  border-bottom: 4px solid var(--saffron);
}
.hero-kicker { font-size: 11px; letter-spacing: 1.2px; text-transform: uppercase; color: #fff; opacity: .8; }
.hero-title { margin: 2px 0 0; font-size: 26px; font-weight: 700; line-height: 1.2; color: #fff !important; }
.hero-sub { margin-top: 4px; font-size: 13px; color: #fff; opacity: .85; }
.hero-link {
  display: inline-block;
  padding: 9px 16px;
  border-radius: 10px;
  background: #fff;
  color: var(--green-900);
  font-weight: 600;
  font-size: 13px;
  text-decoration: none;
}
.hero-link:hover { background: var(--saffron-soft); }

/* KPI cards */
.kpi {
  display: flex;
  align-items: center;
  gap: 12px;
  height: 100%;
  padding: 14px 16px;
  border: 1px solid var(--line);
  border-left: 4px solid var(--green-700);
  border-radius: 14px;
  background: #fff;
  box-shadow: 0 2px 8px rgba(27, 42, 32, 0.05);
}
.kpi-saffron { border-left-color: var(--saffron); }
.kpi-link { cursor: pointer; transition: box-shadow .15s, transform .15s; }
.kpi-link:hover { box-shadow: 0 6px 18px rgba(14, 122, 62, 0.18); transform: translateY(-1px); }
.kpi-link:focus-visible { outline: 3px solid var(--saffron); outline-offset: 2px; }
.kpi-icon {
  display: grid;
  place-items: center;
  width: 40px;
  height: 40px;
  border-radius: 12px;
  background: var(--green-50);
  color: var(--green-700);
  flex: 0 0 auto;
}
.kpi-saffron .kpi-icon { background: var(--saffron-soft); color: var(--saffron); }
.kpi-label { font-size: 11px; color: var(--muted); text-transform: uppercase; letter-spacing: .6px; }
.kpi-value { font-size: 24px; font-weight: 700; line-height: 1.15; margin-top: 2px; }

/* Panels */
.panel {
  padding: 18px 20px;
  border: 1px solid var(--line);
  border-radius: 14px;
  background: #fff;
  box-shadow: 0 2px 8px rgba(27, 42, 32, 0.05);
}
.panel-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
.panel-title { font-size: 16px; font-weight: 700; }
.panel-sub { font-size: 12px; color: var(--muted); margin-top: 2px; }
.empty { color: var(--muted); font-size: 13px; padding: 12px 0; }

/* Payroll run */
.run-row { display: flex; align-items: stretch; gap: 14px; flex-wrap: wrap; }
.run-month {
  min-width: 150px;
  padding: 14px 16px;
  border: 1px solid transparent;
  border-radius: 12px;
  background: var(--green-50);
  font: inherit;
  color: var(--ink);
  text-align: left;
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.run-month-btn { cursor: pointer; transition: border-color .15s, box-shadow .15s; }
.run-month-btn:hover:not(:disabled) { border-color: var(--green-700); box-shadow: 0 4px 12px rgba(14, 122, 62, 0.14); }
.run-month-btn:focus-visible { outline: 3px solid var(--saffron); outline-offset: 2px; }
.run-month-btn:disabled { cursor: default; }
.run-month-open { border-color: var(--green-700); }
.run-month-value { font-size: 20px; font-weight: 700; color: var(--green-900); margin-top: 2px; }
.caret { font-size: 13px; color: var(--saffron); margin-left: 4px; }

/* Month picker */
.month-picker {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 14px;
  padding-top: 14px;
  border-top: 1px dashed var(--line);
}
.month-chip {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 2px;
  min-width: 150px;
  padding: 9px 14px;
  border: 1px solid var(--line);
  border-radius: 10px;
  background: #fff;
  font: inherit;
  text-align: left;
  cursor: pointer;
  color: var(--ink);
  transition: border-color .15s, background .15s;
}
.month-chip:hover { border-color: var(--green-700); background: var(--green-50); }
.month-chip:focus-visible { outline: 3px solid var(--saffron); outline-offset: 2px; }
.month-chip-active { border-color: var(--green-700); background: var(--green-50); box-shadow: inset 3px 0 0 var(--saffron); }
.month-chip-month { font-weight: 700; color: var(--green-900); }
.month-chip-meta { font-size: 12px; color: var(--muted); }
.run-amount {
  flex: 1 1 260px;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 2px;
  padding: 14px 18px;
  border: 1px solid var(--green-700);
  border-radius: 12px;
  background: linear-gradient(135deg, #fff 0%, var(--saffron-soft) 100%);
  cursor: pointer;
  text-align: left;
  font: inherit;
  color: var(--ink);
  transition: box-shadow .15s, transform .15s;
}
.run-amount:hover { box-shadow: 0 6px 18px rgba(14, 122, 62, 0.18); transform: translateY(-1px); }
.run-amount:focus-visible { outline: 3px solid var(--saffron); outline-offset: 2px; }
.run-amount-open { border-color: var(--saffron); }
.run-amount-value { font-size: 26px; font-weight: 700; color: var(--green-900); }
.run-amount-hint { font-size: 12px; color: var(--saffron); font-weight: 600; }

/* Drill-down */
.run-detail { margin-top: 16px; padding-top: 16px; border-top: 1px dashed var(--line); }
.run-totals {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
  gap: 10px;
  margin-bottom: 14px;
}
.run-totals > div {
  padding: 10px 12px;
  border-radius: 10px;
  background: var(--green-50);
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.run-totals strong { font-size: 15px; }
.run-totals .net { color: var(--green-900); }
.emp-name { font-weight: 600; }
.run-table :deep(th) { font-size: 11px !important; text-transform: uppercase; letter-spacing: .4px; color: var(--muted) !important; }
</style>
