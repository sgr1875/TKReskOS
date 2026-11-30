<script lang="ts" setup>
import { useRoute, useRouter } from 'vue-router'
import * as api from '@/modules/hrms/api/hrms.api.ts'
import HrmsDatePicker from '@/modules/hrms/components/HrmsDatePicker.vue'
import { RBI_BANKS } from '@/modules/hrms/constants/rbiBanks.ts'

const route = useRoute()
const router = useRouter()
const editingId = computed(() => (route.params.id ? Number(route.params.id) : null))

const loading = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const meta = ref<any>({ can_see_sensitive: false, departments: [], designations: [], managers: [], shifts: [] })

const statusItems = [
  { title: 'Active', value: 'active' },
  { title: 'On leave', value: 'on_leave' },
  { title: 'Terminated', value: 'terminated' },
  { title: 'Resigned', value: 'resigned' },
]
const genderItems = [{ title: 'Male', value: 'male' }, { title: 'Female', value: 'female' }, { title: 'Other', value: 'other' }]
const maritalItems = [{ title: 'Single', value: 'single' }, { title: 'Married', value: 'married' }, { title: 'Other', value: 'other' }]
const weekdays = [
  { title: 'Mon', value: 1 }, { title: 'Tue', value: 2 }, { title: 'Wed', value: 3 }, { title: 'Thu', value: 4 },
  { title: 'Fri', value: 5 }, { title: 'Sat', value: 6 }, { title: 'Sun', value: 7 },
]

const blank = () => ({
  branch_id: null as number | null, employee_code: '', name: '', email: '', phone: '', emergency_contact: '', id_number: '',
  date_of_birth: null as string | null, gender: null as string | null, marital_status: null as string | null,
  department_id: null as number | null, designation_id: null as number | null, manager_id: null as number | null,
  joined_on: new Date().toISOString().slice(0, 10), termination_date: null as string | null, termination_reason: '', status: 'active',
  present_address: '', permanent_address: '',
  bank_name: '', bank_branch: '', bank_account_name: '', bank_ifsc: '', bank_city: '', bank_state: '', bank_address: '', notes: '',
})
const form = reactive<any>(blank())



// The input shows only the 10 digits; the stored value is +91 followed by them.
const phoneDigits = computed<string>({
  get: () => String(form.phone ?? '').replace(/^\+?91/, '').replace(/\D/g, ''),
  set: (value: string) => {
    const digits = value.replace(/\D/g, '').slice(0, 10)
    form.phone = digits ? `+91${digits}` : ''
  },
})
const shifts = ref<any[]>([])

// Emergency contact uses the same +91 10-digit entry as the phone number.
const emergencyDigits = computed<string>({
  get: () => String(form.emergency_contact ?? '').replace(/^\+?91/, '').replace(/\D/g, ''),
  set: (value: string) => {
    const digits = value.replace(/\D/g, '').slice(0, 10)
    form.emergency_contact = digits ? `+91${digits}` : ''
  },
})

const branchItems = computed(() => (meta.value.branches ?? []).map((b: any) => ({ title: b.name ?? `Branch ${b.id}`, value: b.id })))
let hydrating = false
function metaParams() {
  return { branch_id: form.branch_id ?? undefined, department_id: form.department_id ?? undefined }
}
async function reloadMeta() {
  meta.value = (await api.employeeFormMeta(metaParams())).data.body
}
watch(() => form.branch_id, async () => {
  if (hydrating) return
  form.department_id = null
  form.designation_id = null
  await reloadMeta()
})
watch(() => form.department_id, async () => {
  if (hydrating) return
  form.designation_id = null
  await reloadMeta()
})

const managerItems = computed(() => meta.value.managers.filter((m: any) => m.id !== editingId.value)
  .map((m: any) => ({ title: `${m.name} (${m.employee_code})`, value: m.id })))
const departmentItems = computed(() => meta.value.departments.map((d: any) => ({ title: d.name, value: d.id })))
const designationItems = computed(() => meta.value.designations.map((d: any) => ({ title: d.name, value: d.id })))
const shiftItems = computed(() => meta.value.shifts.map((s: any) => ({
  title: `${s.name} ${String(s.start_time).slice(0, 5)}–${String(s.end_time).slice(0, 5)}`, value: s.id,
})))

const dateOnly = (v: any) => (v ? String(v).slice(0, 10) : null)

function message(e: any, fallback: string) {
  const d = e?.response?.data
  if (d?.errors) return Object.values(d.errors).flat().join(' ')

  return d?.message || fallback
}

function newShiftRow() {
  shifts.value.push({ shift_template_id: null, effective_from: form.joined_on, effective_to: null, working_days: [1, 2, 3, 4, 5] })
}

// Bank details. The name list is the RBI register; a bank returned by the IFSC lookup that is not in
// the list is added so the saved value still shows.
const bankBusy = ref(false)
const bankError = ref<string | null>(null)
const bankItems = computed(() => {
  const list = [...RBI_BANKS]
  if (form.bank_name && !list.includes(form.bank_name)) list.unshift(form.bank_name)

  return list
})

function onIfscInput(value: string) {
  form.bank_ifsc = value.toUpperCase().replace(/\s/g, '')
  if (/^[A-Z]{4}0[A-Z0-9]{6}$/.test(form.bank_ifsc)) lookupIfsc()
}

// Maps a bank name from the IFSC directory ("HDFC Bank") to its RBI register name ("HDFC Bank Limited").
function rbiBankName(name: string | null | undefined): string | null {
  if (!name) return null
  const wanted = name.trim().toLowerCase()

  return RBI_BANKS.find(b => b.toLowerCase() === wanted)
    ?? RBI_BANKS.find(b => b.toLowerCase().startsWith(wanted))
    ?? null
}

async function lookupIfsc() {
  bankBusy.value = true
  bankError.value = null
  try {
    const b = (await api.ifscLookup(form.bank_ifsc)).data.body
    form.bank_name = rbiBankName(b.bank_name) ?? form.bank_name
    form.bank_branch = b.bank_branch ?? ''
    form.bank_address = b.bank_address ?? ''
    form.bank_city = b.bank_city ?? ''
    form.bank_state = b.bank_state ?? ''
  } catch (e: any) {
    bankError.value = message(e, 'IFSC lookup failed. Enter the bank details manually.')
  } finally {
    bankBusy.value = false
  }
}

// "Same as present address" copies the present address into the permanent address.
const sameAddress = ref(false)
watch(sameAddress, (on) => {
  if (on) form.permanent_address = form.present_address ?? ''
})
watch(() => form.present_address, (value) => {
  if (sameAddress.value) form.permanent_address = value ?? ''
})

async function load() {
  loading.value = true
  error.value = null
  try {
    meta.value = (await api.employeeFormMeta()).data.body
    if (editingId.value) {
      const p = (await api.employeeProfile(editingId.value)).data.body
      const e = p.employee
      hydrating = true
      Object.assign(form, blank(), {
        ...e,
        date_of_birth: dateOnly(e.date_of_birth), termination_date: dateOnly(e.termination_date),
        joined_on: dateOnly(e.joined_on),
        present_address: e.present_address ?? '', permanent_address: e.permanent_address ?? '',
      })
      sameAddress.value = !!e.present_address && e.present_address === e.permanent_address
      shifts.value = p.shifts.map((s: any) => ({ ...s, effective_from: dateOnly(s.effective_from), effective_to: dateOnly(s.effective_to) }))
      await nextTick()
      hydrating = false
      meta.value = (await api.employeeFormMeta(metaParams())).data.body
    } else {
      Object.assign(form, blank())
      shifts.value = []
    }
  } catch (e: any) {
    error.value = message(e, 'Could not load the employee.')
  } finally {
    loading.value = false
  }
}

function basicPayload() {
  const out: Record<string, unknown> = {}
  const fields = ['branch_id', 'employee_code', 'name', 'email', 'phone', 'emergency_contact', 'date_of_birth', 'gender', 'marital_status',
    'department_id', 'designation_id', 'manager_id', 'joined_on', 'termination_date', 'status', 'present_address',
    'permanent_address', 'notes', 'termination_reason']
  for (const f of fields) {
    out[f] = form[f] === '' ? null : form[f]
  }
  // Termination date and reason only apply to resigned or terminated employees.
  if (!['resigned', 'terminated'].includes(form.status)) {
    out.termination_date = null
    out.termination_reason = null
  }
  if (meta.value.can_see_sensitive) {
    for (const f of ['id_number', 'bank_name', 'bank_branch', 'bank_account_name', 'bank_ifsc', 'bank_city', 'bank_state', 'bank_address']) {
      out[f] = form[f] === '' ? null : form[f]
    }
  }

  return out
}

async function save() {
  saving.value = true
  error.value = null
  try {
    const payload = basicPayload()
    let id = editingId.value
    if (id) {
      await api.saveEmployee(id, payload)
    } else {
      id = (await api.saveEmployee(null, payload)).data.body.id
    }
    await api.saveEmployeeShifts(id!, shifts.value.map((r) => ({
      shift_template_id: r.shift_template_id,
      effective_from: r.effective_from,
      effective_to: r.effective_to || null,
      working_days: r.working_days,
    })))
    router.push({ name: 'admin.hrms.employee-show', params: { id } })
  } catch (e: any) {
    error.value = message(e, 'Could not save the employee.')
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<template>
  <div>
    <div class="d-flex align-center mb-4 ga-3">
      <VBtn variant="text" prepend-icon="tabler-arrow-left" :to="{ name: 'admin.hrms.employees' }">Employees</VBtn>
      <h2 class="text-h5">{{ editingId ? 'Edit employee' : 'New employee' }}</h2>
    </div>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VProgressLinear v-if="loading" indeterminate />

    <VCard v-else class="mb-4">
      <VCardText>
        <h3 class="text-subtitle-1 mb-3">Basic information</h3>
        <VRow>
          <VCol cols="12" md="6"><VTextField v-model="form.name" label="Name (English)" /></VCol>
          <VCol cols="12" md="6"><VTextField v-model="form.email" label="Email" type="email" /></VCol>
          <VCol cols="12" md="6"><VTextField v-model="phoneDigits" label="Phone" prefix="+91" inputmode="numeric" maxlength="10" placeholder="10-digit mobile number" /></VCol>
          <VCol cols="12" md="6"><VTextField v-model="emergencyDigits" label="Emergency contact *" prefix="+91" inputmode="numeric" maxlength="10" placeholder="10-digit mobile number" /></VCol>
          <VCol cols="12" md="6"><HrmsDatePicker v-model="form.date_of_birth" label="Date of birth" clearable /></VCol>
          <VCol cols="12" md="6"><VSelect v-model="form.gender" :items="genderItems" clearable label="Gender" /></VCol>
          <VCol cols="12" md="6"><VSelect v-model="form.marital_status" :items="maritalItems" clearable label="Marital status" /></VCol>
          <VCol v-if="meta.can_see_sensitive" cols="12" md="6"><VTextField v-model="form.id_number" label="ID number" /></VCol>
        </VRow>

        <h3 class="text-subtitle-1 mt-6 mb-3">Employee information</h3>
        <VRow>
          <VCol cols="12" md="6"><VSelect v-model="form.branch_id" :items="branchItems" clearable label="Branch" /></VCol>
          <VCol cols="12" md="6"><VTextField v-model="form.employee_code" label="Employee code" /></VCol>
          <VCol cols="12" md="6"><VSelect v-model="form.department_id" :items="departmentItems" clearable label="Department" /></VCol>
          <VCol cols="12" md="6"><VSelect v-model="form.designation_id" :items="designationItems" clearable label="Designation" /></VCol>
          <VCol cols="12" md="6"><VSelect v-model="form.manager_id" :items="managerItems" clearable label="Manager" /></VCol>
          <VCol cols="12" md="6"><HrmsDatePicker v-model="form.joined_on" label="Hire date" /></VCol>
          <VCol cols="12" md="6"><VSelect v-model="form.status" :items="statusItems" label="Status" /></VCol>
          <template v-if="['resigned', 'terminated'].includes(form.status)">
            <VCol cols="12" md="6"><HrmsDatePicker v-model="form.termination_date" :label="form.status === 'terminated' ? 'Termination date' : 'Resigned date'" clearable /></VCol>
            <VCol cols="12" md="6"><VTextarea v-model="form.termination_reason" :label="form.status === 'terminated' ? 'Reason for termination' : 'Reason for resignation'" rows="3" auto-grow /></VCol>
          </template>
        </VRow>

        <h3 class="text-subtitle-1 mt-6 mb-3">Shift assignments</h3>
        <p class="text-medium-emphasis mb-2">Each row applies a shift to the chosen days from the effective-from date. Leave the end date blank to run for one year.</p>
        <VTable density="compact">
          <thead>
            <tr><th>Shift</th><th style="width: 160px">Effective from</th><th style="width: 160px">Effective to</th><th>Working days</th><th /></tr>
          </thead>
          <tbody>
            <tr v-for="(row, i) in shifts" :key="i">
              <td style="min-width: 200px"><VSelect v-model="row.shift_template_id" :items="shiftItems" density="compact" hide-details /></td>
              <td><HrmsDatePicker v-model="row.effective_from" compact /></td>
              <td><HrmsDatePicker v-model="row.effective_to" compact clearable /></td>
              <td style="min-width: 280px"><VSelect v-model="row.working_days" :items="weekdays" density="compact" hide-details multiple chips closable-chips /></td>
              <td><VBtn icon="tabler-trash" size="small" variant="text" color="error" @click="shifts.splice(i, 1)" /></td>
            </tr>
          </tbody>
        </VTable>
        <VBtn class="mt-3" variant="tonal" prepend-icon="tabler-plus" @click="newShiftRow">Add assignment</VBtn>

        <h3 class="text-subtitle-1 mt-6 mb-3">Address</h3>
        <VRow>
          <VCol cols="12" md="6"><VTextarea v-model="form.present_address" label="Present address" rows="3" /></VCol>
          <VCol cols="12" md="6">
            <VCheckbox v-model="sameAddress" label="Same as present address" density="compact" hide-details class="mb-2" />
            <VTextarea v-model="form.permanent_address" :readonly="sameAddress" label="Permanent address" rows="3" />
          </VCol>
        </VRow>

        <template v-if="meta.can_see_sensitive">
          <h3 class="text-subtitle-1 mt-6 mb-3">Bank information</h3>
          <VRow>
            <VCol cols="12" md="4">
              <VTextField
                :model-value="form.bank_ifsc"
                label="IFSC code"
                maxlength="11"
                placeholder="e.g. SBIN0000001"
                :loading="bankBusy"
                :error-messages="bankError ? [bankError] : []"
                :hint="bankBusy ? 'Looking up bank details…' : 'Bank details fill in automatically'"
                persistent-hint
                @update:model-value="onIfscInput"
              />
            </VCol>
            <VCol cols="12" md="4">
              <VAutocomplete v-model="form.bank_name" :items="bankItems" label="Bank name" clearable />
            </VCol>
            <VCol cols="12" md="4"><VTextField v-model="form.bank_account_name" label="Account name" /></VCol>
            <VCol cols="12" md="4"><VTextField v-model="form.bank_branch" label="Branch name" /></VCol>
            <VCol cols="12" md="4"><VTextField v-model="form.bank_city" label="City" /></VCol>
            <VCol cols="12" md="4"><VTextField v-model="form.bank_state" label="State" /></VCol>
            <VCol cols="12"><VTextarea v-model="form.bank_address" label="Branch address" rows="2" /></VCol>
          </VRow>
        </template>

        <h3 class="text-subtitle-1 mt-6 mb-3">Notes</h3>
        <VTextarea v-model="form.notes" label="Notes" rows="3" />

        <div class="d-flex ga-3 mt-6">
          <VBtn color="primary" :loading="saving" :disabled="!form.name || !form.employee_code || !form.joined_on || !form.emergency_contact" @click="save">Save employee</VBtn>
          <VBtn variant="text" :to="{ name: 'admin.hrms.employees' }">Cancel</VBtn>
        </div>
      </VCardText>
    </VCard>
  </div>
</template>
