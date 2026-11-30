<script lang="ts" setup>
import * as api from '@/modules/hrms/api/hrms.api.ts'

const loading = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const info = ref<string | null>(null)
const rows = ref<any[]>([])
const dialog = ref(false)
const editingId = ref<number | null>(null)
const form = reactive({ name: '', is_paid: true, annual_quota_days: 0, is_active: true })

const headers = [
  { title: 'Name', key: 'name' },
  { title: 'Paid', key: 'is_paid' },
  { title: 'Yearly quota (days)', key: 'annual_quota_days' },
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
    rows.value = (await api.leaveTypes()).data.body
  } catch (e: any) {
    error.value = message(e, 'Could not load leave types.')
  } finally {
    loading.value = false
  }
}

function openNew() {
  editingId.value = null
  Object.assign(form, { name: '', is_paid: true, annual_quota_days: 0, is_active: true })
  dialog.value = true
}

function openEdit(row: any) {
  editingId.value = row.id
  Object.assign(form, { name: row.name, is_paid: !!row.is_paid, annual_quota_days: Number(row.annual_quota_days), is_active: !!row.is_active })
  dialog.value = true
}

async function save() {
  saving.value = true
  error.value = null
  try {
    await api.saveLeaveType(editingId.value, { ...form })
    info.value = `Saved ${form.name}.`
    dialog.value = false
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not save the leave type.')
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<template>
  <div>
    <div v-if="dialog" class="mb-4">
      <VCard>
        <VCardTitle>{{ editingId ? 'Edit leave type' : 'New leave type' }}</VCardTitle>
        <VCardText>
          <VTextField v-model="form.name" label="Name (e.g. Casual, Sick)" />
          <VCheckbox v-model="form.is_paid" label="Paid" />
          <VTextField v-model.number="form.annual_quota_days" label="Yearly quota in days (0 = no limit)" type="number" min="0" />
          <VCheckbox v-model="form.is_active" label="Active" />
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
        Leave types
        <VSpacer />
        <VBtn color="primary" prepend-icon="tabler-plus" @click="openNew">Add leave type</VBtn>
      </VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis">
          Paid types count toward payroll. A yearly quota of 0 means no limit. Inactive types can't be requested.
        </p>
      </VCardText>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VAlert v-if="info" class="mb-4" closable type="success" variant="tonal" @click:close="info = null">{{ info }}</VAlert>

    <VCard>
      <VDataTable :headers="headers" :items="rows" :loading="loading" item-value="id" density="compact">
        <template #item.is_paid="{ item }">
          <VChip size="small" variant="tonal" :color="item.is_paid ? 'success' : 'default'">{{ item.is_paid ? 'paid' : 'unpaid' }}</VChip>
        </template>
        <template #item.is_active="{ item }">
          <VChip size="small" variant="tonal" :color="item.is_active ? 'success' : 'default'">{{ item.is_active ? 'yes' : 'no' }}</VChip>
        </template>
        <template #item.annual_quota_days="{ item }">{{ Number(item.annual_quota_days) || 'no limit' }}</template>
        <template #item.actions="{ item }">
          <VBtn size="small" variant="text" @click="openEdit(item)">Edit</VBtn>
        </template>
      </VDataTable>
    </VCard>

  </div>
</template>
