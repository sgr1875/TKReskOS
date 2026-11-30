<script lang="ts" setup>
import * as api from '@/modules/indent/api/indent.api.ts'
import { indentBranchId } from '@/modules/indent/composables/indentBranch.ts'

interface Line { ingredient_id: number | null, unit_id: number | null, default_qty: string, remarks: string }

const loading = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const rows = ref<any[]>([])
const meta = ref<any>({ departments: [], ingredients: [], branches: [], requires_branch: false })
const departmentFilter = ref<number | null>(null)
const dialog = ref(false)
const editingId = ref<number | null>(null)
const draft = reactive({ department_id: null as number | null, name: '', is_active: true, items: [] as Line[] })

const headers = [
  { title: 'Template', key: 'name' },
  { title: 'Department', key: 'department.name' },
  { title: 'Items', key: 'items_count' },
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
    meta.value = (await api.indentMeta()).data.body
    rows.value = (await api.indentTemplates(departmentFilter.value)).data.body ?? []
  } catch (e: any) {
    error.value = message(e, 'Could not load templates.')
  } finally {
    loading.value = false
  }
}

function addLine() {
  draft.items.push({ ingredient_id: null, unit_id: null, default_qty: '', remarks: '' })
}

// Alt+I adds an item row and puts the cursor in its Item field.
async function addLineAndFocus() {
  addLine()
  await nextTick()
  const rows = document.querySelectorAll<HTMLElement>('[data-item-row]')
  rows[rows.length - 1]?.querySelector<HTMLInputElement>('input')?.focus()
}

function onAddItemShortcut(event: KeyboardEvent) {
  if (!event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return
  if (event.key.toLowerCase() !== 'i') return
  event.preventDefault()
  addLineAndFocus()
}

// Picking an item pre-selects its own unit; the user can still change the UOM.
function defaultUnit(line: Line, ingredientId: number | null) {
  line.unit_id = meta.value.ingredients.find((i: any) => i.id === ingredientId)?.unit_id ?? null
}

// Only the item's stock unit and the units that convert to it (e.g. kg with g, never kg with units).
function unitsFor(line: { ingredient_id: number | null }) {
  const ingredient = meta.value.ingredients.find((i: any) => i.id === line.ingredient_id)
  if (!ingredient?.unit_ids) return meta.value.units

  return meta.value.units.filter((u: any) => ingredient.unit_ids.includes(u.id))
}

async function open(id: number | null) {
  editingId.value = id
  error.value = null
  if (!id) {
    Object.assign(draft, { department_id: departmentFilter.value, name: '', is_active: true, items: [] })
    addLine()
    dialog.value = true

    return
  }
  try {
    const t = (await api.indentTemplate(id)).data.body

    Object.assign(draft, {
      department_id: t.department?.id ?? null,
      name: t.name,
      is_active: t.is_active,
      items: t.items.map((i: any) => ({ ingredient_id: i.ingredient?.id ?? null, unit_id: i.unit?.id ?? null, default_qty: String(Number(i.default_qty)), remarks: i.remarks ?? '' })),
    })
    dialog.value = true
  } catch (e: any) {
    error.value = message(e, 'Could not open the template.')
  }
}

async function save() {
  saving.value = true
  error.value = null
  try {
    await api.saveIndentTemplate(editingId.value, {
      department_id: draft.department_id,
      name: draft.name,
      is_active: draft.is_active,
      items: draft.items.filter(line => line.ingredient_id).map(line => ({
        ingredient_id: line.ingredient_id,
        unit_id: line.unit_id,
        default_qty: line.default_qty,
        remarks: line.remarks || null,
      })),
    })
    dialog.value = false
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not save the template.')
  } finally {
    saving.value = false
  }
}

async function remove(row: any) {
  error.value = null
  try {
    await api.deleteIndentTemplate(row.id)
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not delete the template.')
  }
}

watch([departmentFilter, indentBranchId], load)
onMounted(() => {
  load()
  window.addEventListener('keydown', onAddItemShortcut)
})

onUnmounted(() => window.removeEventListener('keydown', onAddItemShortcut))
</script>

<template>
  <div>
    <VCard v-if="!dialog" class="mb-4">
      <VCardTitle class="d-flex align-center">
        Department templates
        <VSpacer />
        <VBtn color="primary" prepend-icon="tabler-plus" @click="open(null)">New template</VBtn>
      </VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis mb-4">
          A template is a saved item list for one department. Users load it into a new indent and adjust the quantities.
        </p>
        <div class="d-flex flex-wrap ga-3">
          <VSelect
            v-if="meta.requires_branch"
            v-model="indentBranchId"
            :items="meta.branches"
            item-title="name"
            item-value="id"
            label="Branch"
            clearable
            density="compact"
            style="max-inline-size: 240px"
          />
          <VSelect
            v-model="departmentFilter"
            :items="meta.departments"
            item-title="name"
            item-value="id"
            label="Department"
            clearable
            density="compact"
            style="max-inline-size: 240px"
          />
        </div>
      </VCardText>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>

    <VCard v-if="!dialog">
      <VDataTable :headers="headers" :items="rows" :loading="loading" item-value="id">
        <template #item.actions="{ item }">
          <VBtn icon="tabler-pencil" size="small" variant="text" @click="open(item.id)" />
          <VBtn icon="tabler-trash" size="small" variant="text" color="error" @click="remove(item)" />
        </template>
        <template #no-data>
          <div class="pa-6 text-medium-emphasis">No templates yet. Create one for a department.</div>
        </template>
      </VDataTable>
    </VCard>

    <VCard v-if="dialog">
      <VCardTitle>{{ editingId ? 'Edit template' : 'New template' }}</VCardTitle>
      <VCardText>
        <VRow>
          <VCol cols="12" md="5">
            <VSelect
              v-model="draft.department_id"
              :items="meta.departments"
              item-title="name"
              item-value="id"
              label="Department"
              :hint="draft.department_id ? '' : 'Choose a department to save this template'"
              persistent-hint
            />
          </VCol>
          <VCol cols="12" md="5">
            <VTextField v-model="draft.name" label="Template name" maxlength="120" />
          </VCol>
          <VCol cols="12" md="2" class="d-flex align-center">
            <VSwitch v-model="draft.is_active" label="Active" color="primary" hide-details />
          </VCol>
        </VRow>

        <div class="d-flex align-center mt-2 mb-2">
          <span class="text-subtitle-1">Items</span>
          <VSpacer />
          <VBtn variant="tonal" size="small" prepend-icon="tabler-plus" title="Shortcut: Alt+I" @click="addLineAndFocus">Add item <span class="text-caption ms-2">Alt+I</span></VBtn>
        </div>

        <VRow class="text-medium-emphasis text-caption font-weight-bold mb-1">
          <VCol cols="12" md="5">ITEM</VCol>
          <VCol cols="6" md="1">UOM</VCol>
          <VCol cols="6" md="2">DEFAULT QTY</VCol>
          <VCol cols="12" md="3">REMARK</VCol>
          <VCol cols="auto" />
        </VRow>
        <VRow v-for="(line, index) in draft.items" :key="index" data-item-row class="align-center">
          <VCol cols="12" md="5">
            <VSelect v-model="line.ingredient_id" :items="meta.ingredients" item-title="name" item-value="id" label="Item" hide-details @update:model-value="(v: number | null) => defaultUnit(line, v)" />
          </VCol>
          <VCol cols="6" md="1">
            <VSelect v-model="line.unit_id" :items="unitsFor(line)" item-title="label" item-value="id" label="UOM" hide-details />
          </VCol>
          <VCol cols="6" md="2">
            <VTextField v-model="line.default_qty" label="Default qty" inputmode="decimal" hide-details />
          </VCol>
          <VCol cols="12" md="3">
            <VTextField v-model="line.remarks" label="Remark" hide-details />
          </VCol>
          <VCol cols="auto">
            <VBtn icon="tabler-trash" variant="text" color="error" :disabled="draft.items.length === 1" @click="draft.items.splice(index, 1)" />
          </VCol>
        </VRow>
      </VCardText>
      <VCardActions>
        <VBtn variant="text" @click="dialog = false">Back to templates</VBtn>
        <VSpacer />
        <VBtn color="primary" :loading="saving" :disabled="!draft.department_id || !draft.name" @click="save">Save template</VBtn>
      </VCardActions>
    </VCard>
  </div>
</template>
