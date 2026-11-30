<script lang="ts" setup>
import * as api from '@/modules/hrms/api/hrms.api.ts'

const loading = ref(false)
const saving = ref<number | null>(null)
const error = ref<string | null>(null)
const info = ref<string | null>(null)
const users = ref<any[]>([])
const branches = ref<any[]>([])

const branchItems = computed(() => branches.value.map((b: any) => ({ title: b.name ?? `Branch ${b.id}`, value: b.id })))

const headers = [
  { title: 'User', key: 'name' },
  { title: 'Email', key: 'email' },
  { title: 'Branches (empty = all)', key: 'branch_ids', sortable: false },
  { title: '', key: 'actions', sortable: false },
]

async function load() {
  loading.value = true
  error.value = null
  try {
    const body = (await api.accessUsers()).data.body
    users.value = body.users
    branches.value = body.branches
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not load branch access.'
  } finally {
    loading.value = false
  }
}

async function save(u: any) {
  saving.value = u.id
  error.value = null
  try {
    await api.saveAccess(u.id, u.branch_ids)
    info.value = `Saved branch access for ${u.name}.`
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not save branch access.'
  } finally {
    saving.value = null
  }
}

onMounted(load)
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardTitle>Branch access</VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis">
          Choose the branches each user can see in HR. A user with no branch selected sees every branch.
          A branch user sees only employees in those branches, and cannot see payroll or the audit log.
        </p>
      </VCardText>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VAlert v-if="info" class="mb-4" closable type="success" variant="tonal" @click:close="info = null">{{ info }}</VAlert>

    <VCard>
      <VDataTable :headers="headers" :items="users" :loading="loading" item-value="id" density="compact">
        <template #item.branch_ids="{ item }">
          <VSelect v-model="item.branch_ids" :items="branchItems" multiple chips closable-chips density="compact" hide-details style="min-width: 320px" />
        </template>
        <template #item.actions="{ item }">
          <VBtn size="small" color="primary" variant="tonal" :loading="saving === item.id" @click="save(item)">Save</VBtn>
        </template>
        <template #no-data>No users.</template>
      </VDataTable>
    </VCard>
  </div>
</template>
