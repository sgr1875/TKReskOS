<script lang="ts" setup>
import * as api from '@/modules/hrms/api/hrms.api.ts'
import CsvImport from '@/modules/hrms/components/CsvImport.vue'

// One page for the HR masters. The route passes `resource` and `title`.
// Departments are read-only here: they are maintained in Indent Masters.
const props = defineProps<{ resource: string; title: string }>()

const loading = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const info = ref<string | null>(null)
const rows = ref<any[]>([])
const branches = ref<any[]>([])
const departments = ref<any[]>([])
const dialog = ref(false)
const editingId = ref<number | null>(null)

const emptyForm = () => ({
  name: '',
  holiday_date: new Date().toISOString().slice(0, 10),
  is_required: false,
  branch_id: null as number | null,
  department_id: null as number | null,
  description: '',
  salary_grade: '',
  is_active: true,
})
const form = reactive<any>(emptyForm())

const isHoliday = computed(() => props.resource === 'holidays')
const isDocument = computed(() => props.resource === 'document-types')
const isDesignation = computed(() => props.resource === 'designations')
const isDepartment = computed(() => props.resource === 'departments')

const branchName = (id: number | null) => branches.value.find((b: any) => b.id === id)?.name ?? '-'
const departmentName = (id: number | null) => departments.value.find((d: any) => d.id === id)?.name ?? '-'

// Departments offered in the form: those attached to the chosen branch, or unassigned ones.
const departmentOptions = computed(() =>
  departments.value.filter((d: any) => !form.branch_id || d.branch_id === null || d.branch_id === form.branch_id),
)

const headers = computed(() => {
  const cols: any[] = []
  if (isHoliday.value) {
    cols.push({ title: 'Date', key: 'holiday_date' }, { title: 'Holiday', key: 'name' })
  } else if (isDepartment.value) {
    cols.push({ title: 'Department', key: 'name' }, { title: 'Branch', key: 'branch' })
  } else if (isDesignation.value) {
    cols.push(
      { title: 'Designation', key: 'name' },
      { title: 'Branch', key: 'branch' },
      { title: 'Department', key: 'department' },
      { title: 'Salary grade', key: 'salary_grade' },
      { title: 'Active', key: 'is_active' },
    )
  } else {
    cols.push({ title: 'Name', key: 'name' })
  }
  if (isDocument.value) cols.push({ title: 'Required', key: 'is_required' })
  if (!isDepartment.value) cols.push({ title: '', key: 'actions', sortable: false })

  return cols
})

function message(e: any, fallback: string) {
  const d = e?.response?.data
  if (d?.errors) return Object.values(d.errors).flat().join(' ')

  return d?.message || fallback
}

async function load() {
  loading.value = true
  error.value = null
  try {
    const [list, meta] = await Promise.all([api.masters(props.resource), api.employeeFormMeta()])
    branches.value = meta.data.body?.branches ?? []
    departments.value = meta.data.body?.departments ?? []
    rows.value = (list.data.body as any[]).map((r: any) => ({
      ...r,
      branch: branchName(r.branch_id ?? null),
      department: departmentName(r.department_id ?? null),
    }))
  } catch (e: any) {
    error.value = message(e, 'Could not load the list.')
  } finally {
    loading.value = false
  }
}

function openNew() {
  editingId.value = null
  Object.assign(form, emptyForm())
  dialog.value = true
}

function openEdit(row: any) {
  editingId.value = row.id
  Object.assign(form, {
    ...emptyForm(),
    name: row.name ?? '',
    holiday_date: String(row.holiday_date ?? '').slice(0, 10),
    is_required: !!row.is_required,
    branch_id: row.branch_id ?? null,
    department_id: row.department_id ?? null,
    description: row.description ?? '',
    salary_grade: row.salary_grade ?? '',
    is_active: row.is_active === undefined ? true : !!row.is_active,
  })
  dialog.value = true
}

async function save() {
  saving.value = true
  error.value = null
  try {
    const payload = isHoliday.value
      ? { holiday_date: form.holiday_date, name: form.name }
      : isDocument.value
        ? { name: form.name, is_required: form.is_required }
        : isDesignation.value
          ? {
              name: form.name,
              branch_id: form.branch_id,
              department_id: form.department_id,
              description: form.description,
              salary_grade: form.salary_grade,
              is_active: form.is_active,
            }
          : { name: form.name }
    await api.saveMaster(props.resource, editingId.value, payload)
    info.value = `Saved ${form.name}.`
    dialog.value = false
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not save.')
  } finally {
    saving.value = false
  }
}

async function remove(row: any) {
  if (!confirm(`Delete ${row.name ?? row.holiday_date}?`)) return
  try {
    await api.deleteMaster(props.resource, row.id)
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not delete.')
  }
}

onMounted(load)
watch(() => props.resource, load)
</script>

<template>
  <div>
    <div v-if="dialog" class="mb-4">
      <VCard>
        <VCardTitle>{{ editingId ? 'Edit' : 'New' }} {{ title.toLowerCase() }}</VCardTitle>
        <VCardText>
          <VRow v-if="isDesignation">
            <VCol cols="12" md="6">
              <VSelect v-model="form.branch_id" :items="branches" item-title="name" item-value="id" label="Branch" clearable />
            </VCol>
            <VCol cols="12" md="6">
              <VSelect v-model="form.department_id" :items="departmentOptions" item-title="name" item-value="id" label="Department" clearable />
            </VCol>
            <VCol cols="12">
              <VTextField v-model="form.name" label="Name (English)" />
            </VCol>
            <VCol cols="12">
              <VTextarea v-model="form.description" label="Description (English)" rows="2" />
            </VCol>
            <VCol cols="12" md="6">
              <VTextField v-model="form.salary_grade" label="Salary Grade" />
            </VCol>
            <VCol cols="12" md="6" class="d-flex align-center">
              <VCheckbox v-model="form.is_active" label="Active" />
            </VCol>
          </VRow>
          <template v-else>
            <VTextField v-if="isHoliday" v-model="form.holiday_date" label="Date" type="date" />
            <VTextField v-model="form.name" :label="isHoliday ? 'Holiday name' : 'Name'" />
            <VCheckbox v-if="isDocument" v-model="form.is_required" label="Required from every employee" />
          </template>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="dialog = false">Cancel</VBtn>
          <VBtn color="primary" :loading="saving" :disabled="!form.name" @click="save">Save</VBtn>
        </VCardActions>
      </VCard>
    </div>
    <VCard class="mb-4">
      <VCardTitle class="d-flex align-center">
        {{ title }}
        <VSpacer />
        <VBtn v-if="!isDepartment" color="primary" prepend-icon="tabler-plus" @click="openNew">Add</VBtn>
      </VCardTitle>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VAlert v-if="info" class="mb-4" closable type="success" variant="tonal" @click:close="info = null">{{ info }}</VAlert>
    <VAlert v-if="isDepartment" class="mb-4" type="info" variant="tonal">
      Departments come from Indent Masters. Add or change them there.
    </VAlert>

    <CsvImport
      v-if="isDesignation"
      class="mb-4"
      title="Import designations from CSV"
      help="Columns: name (required), description, salary_grade, is_active (yes/no). An existing name is updated. Preview first; nothing is saved until you press Save."
      template-url="/v1/hrms/designations/import-template"
      preview-url="/v1/hrms/designations/import-preview"
      import-url="/v1/hrms/designations/import"
      :columns="[{ key: 'name', label: 'Name' }, { key: 'description', label: 'Description' }, { key: 'salary_grade', label: 'Salary grade' }, { key: 'is_active', label: 'Active' }]"
      @saved="load"
    />

    <VCard>
      <VDataTable :headers="headers" :items="rows" :loading="loading" item-value="id" density="compact">
        <template #item.is_required="{ item }">
          <VChip size="small" variant="tonal" :color="item.is_required ? 'warning' : 'default'">{{ item.is_required ? 'yes' : 'no' }}</VChip>
        </template>
        <template #item.is_active="{ item }">
          <VChip size="small" variant="tonal" :color="item.is_active ? 'success' : 'default'">{{ item.is_active ? 'active' : 'inactive' }}</VChip>
        </template>
        <template #item.actions="{ item }">
          <VBtn size="small" variant="text" @click="openEdit(item)">Edit</VBtn>
          <VBtn size="small" variant="text" color="error" @click="remove(item)">Delete</VBtn>
        </template>
      </VDataTable>
    </VCard>

  </div>
</template>
