<script lang="ts" setup>
import * as api from '@/modules/hrms/api/hrms.api.ts'
import CsvImport from '@/modules/hrms/components/CsvImport.vue'

const showEmployeeImport = ref(false)
const employeeImportColumns = [
  { key: 'employee_code', label: 'Code' },
  { key: 'name', label: 'Name' },
  { key: 'joined_on', label: 'Joined' },
  { key: 'designation', label: 'Designation' },
  { key: 'branch', label: 'Branch' },
  { key: 'status', label: 'Status' },
]
const loading = ref(false)
const error = ref<string | null>(null)
const rows = ref<any[]>([])

const headers = [
  { title: 'Code', key: 'employee_code' },
  { title: 'Name', key: 'name' },
  { title: 'Branch', key: 'branch' },
  { title: 'Department', key: 'department' },
  { title: 'Designation', key: 'position' },
  { title: 'Joined', key: 'joined_on' },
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
    rows.value = (await api.employees()).data.body
  } catch (e: any) {
    error.value = message(e, 'Could not load employees.')
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardTitle class="d-flex align-center">
        Employees
        <VSpacer />
        <VBtn variant="outlined" prepend-icon="tabler-file-import" class="me-2" @click="showEmployeeImport = !showEmployeeImport">
          {{ showEmployeeImport ? 'Hide employee import' : 'Import employees (CSV)' }}
        </VBtn>
        <VBtn color="primary" prepend-icon="tabler-user-plus" :to="{ name: 'admin.hrms.employee-new' }">
          Add employee
        </VBtn>
      </VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis">Open an employee to see the profile. Salary, bank and ID details are shown only to users with payroll access.</p>
        <CsvImport
          v-if="showEmployeeImport"
          title="Import employees from CSV"
          help="Required: employee_code, name, joined_on (YYYY-MM-DD), emergency_contact. Designation and branch must match existing names exactly. An existing employee_code is updated. Bank and ID details are not imported."
          template-url="/v1/hrms/employees/import-template"
          preview-url="/v1/hrms/employees/import-preview"
          import-url="/v1/hrms/employees/import"
          :columns="employeeImportColumns"
          @saved="load"
        />
      </VCardText>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>

    <VCard>
      <VDataTable :headers="headers" :items="rows" :loading="loading" item-value="id">
        <template #item.name="{ item }">
          <RouterLink :to="{ name: 'admin.hrms.employee-show', params: { id: item.id } }" class="text-primary">
            {{ item.name }}
          </RouterLink>
        </template>
        <template #item.status="{ item }">
          <VChip
            size="small"
            :color="item.status === 'active' ? 'success' : ['resigned', 'terminated'].includes(item.status) ? 'default' : 'warning'"
            variant="tonal"
          >
            {{ item.status.replace('_', ' ') }}
          </VChip>
        </template>
        <template #item.actions="{ item }">
          <VBtn size="small" variant="text" :to="{ name: 'admin.hrms.employee-edit', params: { id: item.id } }">Edit</VBtn>
        </template>
      </VDataTable>
    </VCard>
  </div>
</template>
