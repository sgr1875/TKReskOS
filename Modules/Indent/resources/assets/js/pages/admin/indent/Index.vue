<script lang="ts" setup>
import * as api from '@/modules/indent/api/indent.api.ts'
import { indentBranchId } from '@/modules/indent/composables/indentBranch.ts'
import { formatIndentDate, formatIndentDateTime } from '@/modules/indent/utils/formatDate.ts'

const loading = ref(false)
const error = ref<string | null>(null)
const rows = ref<any[]>([])
const filters = reactive({ status: null as string | null, search: '' })
const branchInfo = ref<{ requires: boolean, branches: any[] }>({ requires: false, branches: [] })

async function loadBranches() {
  const body = (await api.indentMeta()).data.body

  branchInfo.value = { requires: !!body.requires_branch, branches: body.branches ?? [] }
}

const statuses = [
  'draft', 'pending_approval', 'returned', 'approved', 'rejected', 'withdrawn', 'cancelled',
]

const headers = [
  { title: 'Number', key: 'number' },
  { title: 'Date', key: 'indent_date' },
  { title: 'Department', key: 'department.name' },
  { title: 'Requested by', key: 'requested_by.name' },
  { title: 'Ready by date and time', key: 'required_at' },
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
    const response = await api.indents({ filters: { status: filters.status, search: filters.search || null } })

    rows.value = response.data.body.data ?? response.data.body
  } catch (e: any) {
    error.value = message(e, 'Could not load indents.')
  } finally {
    loading.value = false
  }
}

onMounted(async () => {
  await loadBranches()
  await load()
})
watch(indentBranchId, load)
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardTitle class="d-flex align-center">
        Indents
        <VSpacer />
        <VBtn color="primary" prepend-icon="tabler-plus" :to="{ name: 'admin.indents.new' }">New indent</VBtn>
      </VCardTitle>
      <VCardText>
        <div class="d-flex flex-wrap ga-3">
          <VSelect
            v-if="branchInfo.requires"
            v-model="indentBranchId"
            :items="branchInfo.branches"
            item-title="name"
            item-value="id"
            label="Branch"
            clearable
            density="compact"
            style="max-inline-size: 240px"
          />
          <VSelect
            v-model="filters.status"
            :items="statuses"
            label="Status"
            clearable
            density="compact"
            style="max-inline-size: 220px"
            @update:model-value="load"
          />
          <VTextField
            v-model="filters.search"
            label="Search number"
            density="compact"
            style="max-inline-size: 240px"
            @keyup.enter="load"
          />
          <VBtn variant="tonal" @click="load">Apply</VBtn>
        </div>
      </VCardText>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>

    <VCard>
      <VDataTable :headers="headers" :items="rows" :loading="loading" item-value="id">
        <template #item.number="{ item }">
          <RouterLink :to="{ name: 'admin.indents.show', params: { id: item.id } }">{{ item.number }}</RouterLink>
        </template>
        <template #item.indent_date="{ item }">{{ formatIndentDate(item.indent_date) }}</template>
        <template #item.required_at="{ item }">{{ formatIndentDateTime(item.required_at) }}</template>
        <template #item.status="{ item }">
          <VChip size="small" variant="tonal">{{ item.status.replace('_', ' ') }}</VChip>
        </template>
        <template #item.actions="{ item }">
          <VBtn icon="tabler-eye" size="small" variant="text" :to="{ name: 'admin.indents.show', params: { id: item.id } }" />
        </template>
        <template #no-data>
          <div class="pa-6 text-medium-emphasis">No indents yet. Create one with New indent.</div>
        </template>
      </VDataTable>
    </VCard>
  </div>
</template>
