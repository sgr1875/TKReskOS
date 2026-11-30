<script lang="ts" setup>
import * as api from '@/modules/indent/api/indent.api.ts'
import { indentBranchId } from '@/modules/indent/composables/indentBranch.ts'

const type = ref<'departments' | 'cost-centres' | 'stock-locations'>('departments')
const loading = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const rows = ref<any[]>([])
const departments = ref<any[]>([])
const branchInfo = ref<{ requires: boolean, branches: any[] }>({ requires: false, branches: [] })
const dialog = ref(false)
const editing = ref<any>(null)
const draft = reactive({ name: '', code: '', is_active: true, department_id: null as number | null, locationType: 'store' })

// Department managers and supervisors who can approve indents for their department.
const members = ref<any[]>([])
const memberUsers = ref<any[]>([])
const memberDialog = ref(false)
const memberSaving = ref(false)
const memberError = ref<string | null>(null)
const memberDraft = reactive({ department_id: null as number | null, user_id: null as number | null, role: 'manager' })
const memberHeaders = [
  { title: 'Department', key: 'department' },
  { title: 'User', key: 'user' },
  { title: 'Role', key: 'role' },
  { title: '', key: 'actions', sortable: false },
]
const roleItems = [
  { value: 'manager', title: 'Manager' },
  { value: 'supervisor', title: 'Supervisor' },
]

async function loadMembers() {
  try {
    const body = (await api.indentDepartmentMembers()).data.body
    members.value = body.members ?? []
    memberUsers.value = body.users ?? []
  } catch (e: any) {
    memberError.value = message(e, 'Could not load department approvers.')
  }
}

function openMember() {
  Object.assign(memberDraft, { department_id: null, user_id: null, role: 'manager' })
  memberError.value = null
  memberDialog.value = true
}

async function saveMember() {
  memberSaving.value = true
  memberError.value = null
  try {
    await api.attachDepartmentMember({ department_id: memberDraft.department_id!, user_id: memberDraft.user_id!, role: memberDraft.role })
    memberDialog.value = false
    await loadMembers()
  } catch (e: any) {
    memberError.value = message(e, 'Could not attach this user.')
  } finally {
    memberSaving.value = false
  }
}

async function removeMember(record: any) {
  memberError.value = null
  try {
    await api.detachDepartmentMember(record.id)
    await loadMembers()
  } catch (e: any) {
    memberError.value = message(e, 'Could not remove this user.')
  }
}

const types = [
  { value: 'departments', title: 'Departments' },
  { value: 'cost-centres', title: 'Cost centres' },
  { value: 'stock-locations', title: 'Stores & sections' },
]

const headers = [
  { title: 'Code', key: 'code' },
  { title: 'Name', key: 'name' },
  { title: 'Active', key: 'is_active' },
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
    rows.value = (await api.indentMasters(type.value)).data.body
    departments.value = type.value === 'departments' ? rows.value : (await api.indentMasters('departments')).data.body
  } catch (e: any) {
    error.value = message(e, 'Could not load records.')
  } finally {
    loading.value = false
  }
}

function open(record: any | null) {
  editing.value = record
  Object.assign(draft, {
    name: record?.name ?? '',
    code: record?.code ?? '',
    is_active: record?.is_active ?? true,
    department_id: record?.department_id ?? null,
    locationType: record?.type ?? 'store',
  })
  dialog.value = true
}

async function save() {
  saving.value = true
  error.value = null
  try {
    const payload: Record<string, unknown> = { name: draft.name, code: draft.code, is_active: draft.is_active }

    if (type.value !== 'departments') {
      payload.department_id = draft.department_id
    }

    if (type.value === 'stock-locations') {
      payload.type = draft.locationType
    }

    await api.saveIndentMaster(type.value, editing.value?.id ?? null, payload)
    dialog.value = false
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not save.')
  } finally {
    saving.value = false
  }
}

async function remove(record: any) {
  error.value = null
  try {
    await api.deleteIndentMaster(type.value, record.id)
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not delete this record.')
  }
}

watch(type, load)
watch(indentBranchId, () => { load(); loadMembers() })
onMounted(async () => {
  const body = (await api.indentMeta()).data.body

  branchInfo.value = { requires: !!body.requires_branch, branches: body.branches ?? [] }
  await load()
  await loadMembers()
})
</script>

<template>
  <div>
    <div v-if="dialog" class="mb-4">
      <VCard>
        <VCardTitle>{{ editing ? 'Edit record' : 'Add record' }}</VCardTitle>
        <VCardText>
          <VTextField v-model="draft.name" label="Name" class="mb-3" />
          <VTextField v-model="draft.code" label="Code" class="mb-3" />
          <VSelect
            v-if="type !== 'departments'"
            v-model="draft.department_id"
            :items="departments"
            item-title="name"
            item-value="id"
            label="Department"
            clearable
            class="mb-3"
          />
          <VSelect
            v-if="type === 'stock-locations'"
            v-model="draft.locationType"
            :items="[{ value: 'store', title: 'Store (issues stock)' }, { value: 'section', title: 'Section (receives stock)' }]"
            item-title="title"
            item-value="value"
            label="Type"
            class="mb-3"
          />
          <VSwitch v-model="draft.is_active" label="Active" color="primary" />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="dialog = false">Cancel</VBtn>
          <VBtn color="primary" :loading="saving" :disabled="!draft.name || !draft.code" @click="save">Save</VBtn>
        </VCardActions>
      </VCard>
    </div>
    <div v-if="memberDialog" class="mb-4">
      <VCard>
        <VCardTitle>Attach user to department</VCardTitle>
        <VCardText>
          <VSelect v-model="memberDraft.department_id" :items="departments" item-title="name" item-value="id" label="Department" class="mb-3" />
          <VSelect v-model="memberDraft.user_id" :items="memberUsers" item-title="name" item-value="id" label="User" class="mb-3" />
          <VSelect v-model="memberDraft.role" :items="roleItems" item-title="title" item-value="value" label="Role" />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="memberDialog = false">Cancel</VBtn>
          <VBtn color="primary" :loading="memberSaving" :disabled="!memberDraft.department_id || !memberDraft.user_id" @click="saveMember">Attach</VBtn>
        </VCardActions>
      </VCard>
    </div>
    <VCard class="mb-4">
      <VCardTitle class="d-flex align-center">
        Departments & stores
        <VSpacer />
        <VBtn color="primary" prepend-icon="tabler-plus" @click="open(null)">Add</VBtn>
      </VCardTitle>
      <VCardText>
        <VTabs v-model="type" class="mb-4">
          <VTab v-for="t in types" :key="t.value" :value="t.value">{{ t.title }}</VTab>
        </VTabs>
        <p class="text-medium-emphasis">Indents use these records. Codes are unique within the branch.</p>
        <VSelect
          v-if="branchInfo.requires"
          v-model="indentBranchId"
          :items="branchInfo.branches"
          item-title="name"
          item-value="id"
          label="Branch"
          class="mt-3"
          style="max-inline-size: 320px"
        />
      </VCardText>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>

    <VCard>
      <VDataTable :headers="headers" :items="rows" :loading="loading" item-value="id">
        <template #item.is_active="{ item }">
          <VChip size="small" :color="item.is_active ? 'success' : 'default'" variant="tonal">{{ item.is_active ? 'Active' : 'Off' }}</VChip>
        </template>
        <template #item.actions="{ item }">
          <VBtn icon="tabler-pencil" size="small" variant="text" @click="open(item)" />
          <VBtn icon="tabler-trash" size="small" variant="text" color="error" @click="remove(item)" />
        </template>
      </VDataTable>
    </VCard>


    <VCard class="mt-4">
      <VCardTitle class="d-flex align-center">
        Department managers & supervisors
        <VSpacer />
        <VBtn color="primary" prepend-icon="tabler-plus" @click="openMember">Attach user</VBtn>
      </VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis mb-3">
          Attached users can approve indents for their department at the department approval level.
        </p>
        <VAlert v-if="memberError" class="mb-3" closable type="error" variant="tonal" @click:close="memberError = null">{{ memberError }}</VAlert>
      </VCardText>
      <VDataTable :headers="memberHeaders" :items="members" item-value="id">
        <template #item.role="{ item }">
          <VChip size="small" variant="tonal" color="primary">{{ item.role === 'manager' ? 'Manager' : 'Supervisor' }}</VChip>
        </template>
        <template #item.actions="{ item }">
          <VBtn icon="tabler-trash" size="small" variant="text" color="error" @click="removeMember(item)" />
        </template>
      </VDataTable>
    </VCard>

  </div>
</template>
