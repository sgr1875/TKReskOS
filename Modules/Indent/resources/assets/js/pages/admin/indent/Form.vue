<script lang="ts" setup>
import * as api from '@/modules/indent/api/indent.api.ts'
import { indentBranchId } from '@/modules/indent/composables/indentBranch.ts'
import { formatIndentDate, formatIndentDateTime } from '@/modules/indent/utils/formatDate.ts'

const templates = ref<any[]>([])
const templateId = ref<number | null>(null)

const route = useRoute()
const router = useRouter()
const editId = computed(() => (route.params.id ? Number(route.params.id) : null))

const loading = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const meta = ref<any>({ departments: [], cost_centres: [], stores: [], ingredients: [], priorities: [], branches: [], requires_branch: false })
const form = reactive({
  department_id: null as number | null,
  cost_centre_id: null as number | null,
  issue_store_id: null as number | null,
  priority: 'normal',
  required_at: '',
  purpose: '',
  remarks: '',
  items: [] as Array<{ ingredient_id: number | null, unit_id: number | null, requested_qty: string, remarks: string }>,
})

const costCentres = computed(() => meta.value.cost_centres.filter((c: any) => c.department_id === form.department_id))

function message(e: any, fallback: string) {
  const d = e?.response?.data

  if (d?.errors) return Object.values(d.errors).flat().join(' ')

  return d?.message || fallback
}

function addLine() {
  form.items.push({ ingredient_id: null, unit_id: null, requested_qty: '', remarks: '' })
}

// Alt+I adds an item row and puts the cursor in its Item field, so a list can be typed without the mouse.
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
function defaultUnit(line: { unit_id: number | null }, ingredientId: number | null) {
  line.unit_id = meta.value.ingredients.find((i: any) => i.id === ingredientId)?.unit_id ?? null
}

// Only the item's stock unit and the units that convert to it (e.g. kg with g, never kg with units).
function unitsFor(line: { ingredient_id: number | null }) {
  const ingredient = meta.value.ingredients.find((i: any) => i.id === line.ingredient_id)
  if (!ingredient?.unit_ids) return meta.value.units

  return meta.value.units.filter((u: any) => ingredient.unit_ids.includes(u.id))
}

function removeLine(index: number) {
  form.items.splice(index, 1)
}

async function loadTemplates() {
  templateId.value = null
  templates.value = []
  if (!form.department_id) return
  try {
    templates.value = (await api.indentTemplates(form.department_id)).data.body ?? []
  } catch {
    // Users without template access simply get no template list.
    templates.value = []
  }
}

// Replace the lines with the template's items, each at its default quantity. The user can still edit them.
async function pullTemplate() {
  if (!templateId.value) return
  try {
    const template = (await api.indentTemplate(templateId.value)).data.body

    form.items = template.items.map((item: any) => ({
      ingredient_id: item.ingredient?.id ?? null,
      unit_id: item.unit?.id ?? null,
      requested_qty: String(Number(item.default_qty)),
      remarks: item.remarks ?? '',
    }))
  } catch (e: any) {
    error.value = message(e, 'Could not load the template.')
  }
}

async function load() {
  loading.value = true
  try {
    meta.value = (await api.indentMeta()).data.body

    if (editId.value) {
      const record = (await api.indent(editId.value)).data.body

      Object.assign(form, {
        department_id: record.department?.id ?? null,
        cost_centre_id: record.cost_centre?.id ?? null,
        issue_store_id: record.issue_store?.id ?? null,
        priority: record.priority,
        required_at: String(record.required_at ?? '').slice(0, 16).replace(' ', 'T'),
        purpose: record.purpose,
        remarks: record.remarks ?? '',
        items: record.items.map((item: any) => ({
          ingredient_id: item.ingredient?.id ?? null,
          unit_id: item.unit?.id ?? null,
          requested_qty: item.requested_qty,
          remarks: item.remarks ?? '',
        })),
      })
    } else {
      addLine()
    }
  } catch (e: any) {
    error.value = message(e, 'Could not load the indent form.')
  } finally {
    loading.value = false
  }
}

async function save(submit: boolean) {
  saving.value = true
  error.value = null
  try {
    const payload = {
      ...form,
      required_at: form.required_at.replace('T', ' ') + (form.required_at.length === 16 ? ':00' : ''),
      items: form.items.filter(line => line.ingredient_id).map(line => ({
        ingredient_id: line.ingredient_id,
        unit_id: line.unit_id,
        requested_qty: line.requested_qty,
        remarks: line.remarks || null,
      })),
    }

    const response = await api.saveIndent(editId.value, payload)
    const saved = response.data.body
    const id = saved?.id ?? editId.value

    if (submit) {
      await api.submitIndent(id)
    }

    router.push({ name: 'admin.indents.show', params: { id } })
  } catch (e: any) {
    error.value = message(e, 'Could not save the indent.')
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  load()
  window.addEventListener('keydown', onAddItemShortcut)
})

onUnmounted(() => window.removeEventListener('keydown', onAddItemShortcut))

watch(indentBranchId, () => {
  if (editId.value) return
  Object.assign(form, { department_id: null, cost_centre_id: null, issue_store_id: null, items: [] })
  load()
})

watch(() => form.department_id, loadTemplates)
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardTitle>{{ editId ? 'Edit indent' : 'New indent' }}</VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis">Raising an indent does not move stock. Stores issue after the approval chain.</p>
        <VSelect
          v-if="meta.requires_branch"
          v-model="indentBranchId"
          :items="meta.branches"
          item-title="name"
          item-value="id"
          label="Branch (required)"
          class="mt-3"
          style="max-inline-size: 320px"
        />
      </VCardText>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>

    <VCard class="mb-4">
      <VCardText>
        <VRow>
          <VCol cols="12" md="4">
            <VSelect v-model="form.department_id" :items="meta.departments" item-title="name" item-value="id" label="Department" />
          </VCol>
          <VCol cols="12" md="4">
            <VSelect v-model="form.cost_centre_id" :items="costCentres" item-title="name" item-value="id" label="Cost centre" clearable />
          </VCol>
          <VCol cols="12" md="4">
            <VSelect v-model="form.issue_store_id" :items="meta.stores" item-title="name" item-value="id" label="Issue from store" clearable />
          </VCol>
          <VCol cols="12" md="4">
            <VSelect v-model="form.priority" :items="['normal', 'urgent', 'critical']" label="Priority" />
          </VCol>
          <VCol cols="12" md="4">
            <VTextField v-model="form.required_at" type="datetime-local" label="Ready by date and time" />
            <div class="text-caption text-medium-emphasis mt-1">{{ formatIndentDateTime(form.required_at) }}</div>
          </VCol>
          <VCol cols="12" md="4">
            <VTextField v-model="form.purpose" label="Purpose" />
          </VCol>
          <VCol cols="12">
            <VTextarea v-model="form.remarks" label="Remarks" rows="2" />
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <VCard class="mb-4">
      <VCardTitle class="d-flex align-center">
        Items
        <VSpacer />
        <VBtn variant="tonal" prepend-icon="tabler-plus" title="Shortcut: Alt+I" @click="addLineAndFocus">Add item <span class="text-caption ms-2">Alt+I</span></VBtn>
      </VCardTitle>
      <VCardText>
        <div class="d-flex flex-wrap ga-3 align-center mb-4">
          <VSelect
            v-model="templateId"
            :items="templates"
            item-title="name"
            item-value="id"
            label="Department template"
            :disabled="!form.department_id || !templates.length"
            clearable
            density="compact"
            style="max-inline-size: 320px"
          />
          <VBtn variant="tonal" :disabled="!templateId" @click="pullTemplate">Load template</VBtn>
          <span v-if="form.department_id && !templates.length" class="text-medium-emphasis text-caption">No templates for this department yet.</span>
        </div>
        <VRow v-for="(line, index) in form.items" :key="index" data-item-row class="align-center">
          <VCol cols="12" md="4">
            <VSelect v-model="line.ingredient_id" :items="meta.ingredients" item-title="name" item-value="id" label="Item" @update:model-value="(v: number | null) => defaultUnit(line, v)" />
          </VCol>
          <VCol cols="6" md="2">
            <VSelect v-model="line.unit_id" :items="unitsFor(line)" item-title="label" item-value="id" label="UOM" />
          </VCol>
          <VCol cols="6" md="2">
            <VTextField v-model="line.requested_qty" label="Quantity" inputmode="decimal" />
          </VCol>
          <VCol cols="12" md="3">
            <VTextField v-model="line.remarks" label="Remarks" />
          </VCol>
          <VCol cols="auto">
            <VBtn icon="tabler-trash" variant="text" color="error" :disabled="form.items.length === 1" @click="removeLine(index)" />
          </VCol>
        </VRow>
      </VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn variant="text" :loading="saving" :disabled="loading" @click="save(false)">Save draft</VBtn>
        <VBtn color="primary" :loading="saving" :disabled="loading" @click="save(true)">Submit for approval</VBtn>
      </VCardActions>
    </VCard>
  </div>
</template>
