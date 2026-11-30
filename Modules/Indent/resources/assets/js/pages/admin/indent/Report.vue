<script lang="ts" setup>
import * as api from '@/modules/indent/api/indent.api.ts'
import { indentBranchId } from '@/modules/indent/composables/indentBranch.ts'
import { formatIndentDate } from '@/modules/indent/utils/formatDate.ts'

// Local calendar date. toISOString() is UTC, which lags a day behind in India until 05:30.
const now = new Date()
const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`

const loading = ref(false)
const error = ref<string | null>(null)
const departments = ref<any[]>([])
const filters = reactive({
  from: today.slice(0, 8) + '01',
  to: today,
  department_ids: [] as number[],
})
const report = ref<{ days: any[]; totals: any } | null>(null)

// Inline "View" under a date lists the indents issued that day (no modal).
const openDate = ref<string | null>(null)
const dayRows = ref<any[]>([])
const dayLoading = ref(false)

// Clicking an indent number opens its full detail in a dialog.
const indentDialog = ref(false)
const indentDetail = ref<any | null>(null)
const indentDetailLoading = ref(false)

async function openIndent(id: number) {
  indentDialog.value = true
  indentDetail.value = null
  indentDetailLoading.value = true
  try {
    indentDetail.value = (await api.indent(id)).data.body
  } finally {
    indentDetailLoading.value = false
  }
}

const money = (value: number | null | undefined) => Number(value ?? 0).toFixed(2)

async function loadDepartments() {
  departments.value = (await api.indentMeta()).data.body.departments ?? []
}

async function downloadDay(date: string) {
  const res = await api.indentReportDayExport({
    date,
    department_ids: filters.department_ids,
  })
  const url = URL.createObjectURL(new Blob([res.data]))
  const link = document.createElement('a')
  link.href = url
  link.download = `issued-indents-${date}.xlsx`
  document.body.appendChild(link)
  link.click()
  link.remove()
  URL.revokeObjectURL(url)
}

async function toggleDay(date: string) {
  if (openDate.value === date) {
    openDate.value = null

    return
  }
  openDate.value = date
  dayLoading.value = true
  try {
    dayRows.value = (await api.indentReportDay({
      date,
      department_ids: filters.department_ids,
    })).data.body ?? []
  } finally {
    dayLoading.value = false
  }
}

async function run() {
  if (!indentBranchId.value) {
    report.value = null

    return
  }
  loading.value = true
  error.value = null
  openDate.value = null
  try {
    const res = await api.indentReport({
      from: filters.from,
      to: filters.to,
      department_ids: filters.department_ids,
    })
    report.value = res.data.body
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not load the report.'
  } finally {
    loading.value = false
  }
}

onMounted(async () => {
  await loadDepartments()
  await run()
})

watch(indentBranchId, async () => {
  await loadDepartments()
  await run()
})
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardTitle>Indent report</VCardTitle>
      <VCardText>
        <VRow>
          <VCol cols="12" md="3">
            <VTextField v-model="filters.from" type="date" label="From" />
          </VCol>
          <VCol cols="12" md="3">
            <VTextField v-model="filters.to" type="date" label="To" />
          </VCol>
          <VCol cols="12" md="4">
            <VSelect
              v-model="filters.department_ids"
              :items="departments"
              item-title="name"
              item-value="id"
              label="Departments"
              multiple
              chips
              closable-chips
              clearable
              hint="Leave empty for all departments"
              persistent-hint
            />
          </VCol>
          <VCol cols="12" md="2" class="d-flex align-center">
            <VBtn color="primary" block :loading="loading" @click="run">Apply</VBtn>
          </VCol>
        </VRow>
        <div class="text-caption text-medium-emphasis">
          Draft, cancelled and withdrawn indents are left out. Values use each ingredient's cost per unit.
        </div>
      </VCardText>
    </VCard>

    <VAlert v-if="!indentBranchId" type="info" variant="tonal" class="mb-4">Choose a branch to see its indent report.</VAlert>
    <VAlert v-if="error" type="error" variant="tonal" class="mb-4" closable @click:close="error = null">{{ error }}</VAlert>

    <VCard v-if="report">
      <VTable density="comfortable">
        <thead>
          <tr>
            <th>Date</th>
            <th class="text-end">Indents</th>
            <th class="text-end">Items</th>
            <th class="text-end">Requested value</th>
            <th class="text-end">Approved value</th>
            <th class="text-end">Issued value</th>
          </tr>
        </thead>
        <tbody>
          <template v-for="day in report.days" :key="day.date">
            <tr>
              <td>
                {{ formatIndentDate(day.date) }}
                <VBtn size="x-small" variant="tonal" color="primary" class="ms-2" @click="toggleDay(day.date)">
                  {{ openDate === day.date ? 'Hide' : 'View' }}
                </VBtn>
                <VBtn size="x-small" variant="tonal" color="success" class="ms-1" prepend-icon="tabler-file-spreadsheet" @click="downloadDay(day.date)">
                  Excel
                </VBtn>
              </td>
              <td class="text-end">{{ day.indents }}</td>
              <td class="text-end">{{ day.items }}</td>
              <td class="text-end">{{ money(day.requested_value) }}</td>
              <td class="text-end">{{ money(day.approved_value) }}</td>
              <td class="text-end">{{ money(day.issued_value) }}</td>
            </tr>
            <tr v-if="openDate === day.date">
              <td colspan="6" class="pa-0">
                <div class="pa-3 bg-surface">
                  <div v-if="dayLoading" class="text-medium-emphasis">Loading…</div>
                  <table v-else-if="dayRows.length" class="w-100 text-body-2">
                    <thead>
                      <tr>
                        <th class="text-start">Number</th>
                        <th class="text-start">Department</th>
                        <th class="text-start">Requested by</th>
                        <th class="text-start">Status</th>
                        <th class="text-end">Items</th>
                        <th class="text-end">Issued value</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="row in dayRows" :key="row.id">
                        <td>
                          <VBtn variant="text" color="primary" class="px-0" @click="openIndent(row.id)">{{ row.number }}</VBtn>
                        </td>
                        <td>{{ row.department }}</td>
                        <td>{{ row.requested_by }}</td>
                        <td>{{ row.status.replace(/_/g, ' ') }}</td>
                        <td class="text-end">{{ row.items }}</td>
                        <td class="text-end">{{ money(row.issued_value) }}</td>
                      </tr>
                    </tbody>
                  </table>
                  <div v-else class="text-medium-emphasis">No issued indents on this date.</div>
                </div>
              </td>
            </tr>
          </template>
          <tr v-if="report.days.length === 0">
            <td colspan="6" class="text-center text-medium-emphasis py-6">No indents in this period.</td>
          </tr>
        </tbody>
        <tfoot v-if="report.days.length > 0">
          <tr class="font-weight-bold">
            <td>Total</td>
            <td class="text-end">{{ report.totals.indents }}</td>
            <td class="text-end">{{ report.totals.items }}</td>
            <td class="text-end">{{ money(report.totals.requested_value) }}</td>
            <td class="text-end">{{ money(report.totals.approved_value) }}</td>
            <td class="text-end">{{ money(report.totals.issued_value) }}</td>
          </tr>
        </tfoot>
      </VTable>
    </VCard>

    <VDialog v-model="indentDialog" max-width="960" scrollable>
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between">
          <span>{{ indentDetail?.number ?? 'Indent' }}</span>
          <VBtn icon="tabler-x" variant="text" size="small" @click="indentDialog = false" />
        </VCardTitle>
        <VCardText>
          <div v-if="indentDetailLoading" class="text-medium-emphasis">Loading…</div>
          <template v-else-if="indentDetail">
            <VRow dense class="mb-3">
              <VCol cols="6" md="3"><div class="text-caption text-medium-emphasis">Date</div>{{ formatIndentDate(indentDetail.indent_date) }}</VCol>
              <VCol cols="6" md="3"><div class="text-caption text-medium-emphasis">Department</div>{{ indentDetail.department?.name ?? '—' }}</VCol>
              <VCol cols="6" md="3"><div class="text-caption text-medium-emphasis">Requested by</div>{{ indentDetail.requested_by?.name ?? '—' }}</VCol>
              <VCol cols="6" md="3"><div class="text-caption text-medium-emphasis">Status</div>{{ indentDetail.status.replace(/_/g, ' ') }}</VCol>
            </VRow>
            <VTable density="compact">
              <thead>
                <tr>
                  <th>Item</th>
                  <th>Unit</th>
                  <th class="text-end">Requested</th>
                  <th class="text-end">Approved</th>
                  <th class="text-end">Issued</th>
                  <th class="text-end">Rate</th>
                  <th class="text-end">Issued value</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in indentDetail.items" :key="item.id">
                  <td>{{ item.ingredient?.name }}</td>
                  <td>{{ item.unit?.symbol ?? item.unit?.name ?? '' }}</td>
                  <td class="text-end">{{ item.requested_qty }}</td>
                  <td class="text-end">{{ item.approved_qty ?? '—' }}</td>
                  <td class="text-end">{{ item.issued_qty }}</td>
                  <td class="text-end">{{ money(item.cost_per_unit) }}</td>
                  <td class="text-end">{{ money(item.issued_value) }}</td>
                  <td>{{ item.status.replace(/_/g, ' ') }}</td>
                </tr>
              </tbody>
            </VTable>
            <div class="text-end mt-3 font-weight-bold">
              Issued value: {{ money(indentDetail.value?.issued) }}
            </div>
          </template>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>
