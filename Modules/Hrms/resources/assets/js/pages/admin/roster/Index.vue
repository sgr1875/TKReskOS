<script lang="ts" setup>
import * as api from '@/modules/hrms/api/hrms.api.ts'

const error = ref<string | null>(null)
const info = ref<string | null>(null)
const employees = ref<any[]>([])
const templates = ref<any[]>([])
const roster = ref<any[]>([])
const from = ref(new Date().toISOString().slice(0, 8) + '01')
const to = ref(new Date().toISOString().slice(0, 10))

const branches = ref<any[]>([])
const emptyShift = () => ({ id: null as number | null, branch_id: null as number | null, name: '', description: '', start_time: '09:00', end_time: '17:00', break_minutes: 0, is_active: true })
const shiftForm = reactive<any>(emptyShift())
const assign = reactive({ employee_id: null as number | null, shift_template_id: null as number | null, from: from.value, to: to.value })

const employeeItems = computed(() => employees.value.map((e: any) => ({ title: `${e.name} (${e.employee_code})`, value: e.id })))
const shiftItems = computed(() => templates.value.map((t: any) => ({ title: `${t.name} ${String(t.start_time).slice(0, 5)}–${String(t.end_time).slice(0, 5)}`, value: t.id })))

function message(e: any, fallback: string) {
  const d = e?.response?.data
  if (d?.errors) return Object.values(d.errors).flat().join(' ')

  return d?.message || fallback
}

async function load() {
  error.value = null
  try {
    const [emp, tpl, rst, meta] = await Promise.all([api.employees(), api.shiftTemplates(), api.roster(from.value, to.value), api.employeeFormMeta()])
    branches.value = meta.data.body?.branches ?? []
    employees.value = emp.data.body
    templates.value = tpl.data.body
    roster.value = rst.data.body
  } catch (e: any) {
    error.value = message(e, 'Could not load the roster.')
  }
}

async function saveShift() {
  try {
    const { id, ...payload } = shiftForm
    await api.saveShiftTemplate(id, payload)
    info.value = `Saved shift ${shiftForm.name}.`
    Object.assign(shiftForm, emptyShift())
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not save the shift.')
  }
}

async function assignRoster() {
  try {
    const res = await api.assignShift({ ...assign, employee_id: assign.employee_id!, shift_template_id: assign.shift_template_id })
    info.value = `Updated ${res.data.body.days} day(s).`
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not assign the shift.')
  }
}

const headers = [
  { title: 'Date', key: 'work_date' },
  { title: 'Employee', key: 'employee' },
  { title: 'Shift', key: 'shift' },
]

onMounted(load)
</script>

<template>
  <div>
    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VAlert v-if="info" class="mb-4" closable type="success" variant="tonal" @click:close="info = null">{{ info }}</VAlert>

    <VRow>
      <VCol cols="12" md="5">
        <VCard class="mb-4">
          <VCardTitle>Shift templates</VCardTitle>
          <VCardText>
            <VRow>
              <VCol cols="12"><VSelect v-model="shiftForm.branch_id" :items="branches" item-title="name" item-value="id" label="Branch" /></VCol>
              <VCol cols="12"><VTextField v-model="shiftForm.name" label="Name (English)" /></VCol>
              <VCol cols="6"><VTextField v-model="shiftForm.start_time" label="Start Time" type="time" /></VCol>
              <VCol cols="6"><VTextField v-model="shiftForm.end_time" label="End Time" type="time" /></VCol>
              <VCol cols="6"><VTextField v-model.number="shiftForm.break_minutes" label="Break Minutes" type="number" /></VCol>
              <VCol cols="12"><VTextarea v-model="shiftForm.description" label="Description (English)" rows="2" /></VCol>
              <VCol cols="6"><VCheckbox v-model="shiftForm.is_active" label="Active" /></VCol>
              <VCol cols="6" class="d-flex align-center"><VBtn color="primary" block @click="saveShift">Save shift</VBtn></VCol>
            </VRow>
            <VTable density="compact" class="mt-3">
              <thead><tr><th>Shift</th><th>Branch</th><th>Time</th><th>Break</th></tr></thead>
              <tbody>
                <tr v-for="t in templates" :key="t.id">
                  <td>{{ t.name }}</td>
                  <td>{{ branches.find((b: any) => b.id === t.branch_id)?.name ?? 'All branches' }}</td>
                  <td>{{ String(t.start_time).slice(0, 5) }}–{{ String(t.end_time).slice(0, 5) }}<span v-if="t.crosses_midnight"> (overnight)</span></td>
                  <td>{{ t.break_minutes }} min</td>
                </tr>
              </tbody>
            </VTable>
          </VCardText>
        </VCard>

        <VCard>
          <VCardTitle>Assign shift</VCardTitle>
          <VCardText>
            <VRow>
              <VCol cols="12"><VSelect v-model="assign.employee_id" :items="employeeItems" label="Employee" /></VCol>
              <VCol cols="12"><VSelect v-model="assign.shift_template_id" :items="shiftItems" clearable label="Shift (blank clears the day)" /></VCol>
              <VCol cols="6"><VTextField v-model="assign.from" label="From" type="date" /></VCol>
              <VCol cols="6"><VTextField v-model="assign.to" label="To" type="date" /></VCol>
              <VCol cols="12"><VBtn color="primary" block :disabled="!assign.employee_id" @click="assignRoster">Assign</VBtn></VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="7">
        <VCard>
          <VCardTitle class="d-flex align-center ga-3">
            Roster
            <VSpacer />
            <VTextField v-model="from" density="compact" hide-details type="date" style="max-width: 170px" @change="load" />
            <VTextField v-model="to" density="compact" hide-details type="date" style="max-width: 170px" @change="load" />
          </VCardTitle>
          <VDataTable :headers="headers" :items="roster" item-value="work_date" density="compact" />
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
