<script lang="ts" setup>
import * as api from '@/modules/order/api/packingServing.api.ts'

const loading = ref(false)
const savingId = ref<number | null>(null)
const error = ref<string | null>(null)
const info = ref<string | null>(null)
const search = ref('')

type Row = { id: number; name: string; packing_charge: number; takeaway_available: boolean; windows: string[]; text: string }
const rows = ref<Row[]>([])

const headers = [
  { title: 'Product', key: 'name' },
  { title: 'Takeaway', key: 'takeaway_available', width: 110 },
  { title: 'Packing per unit (₹)', key: 'packing', width: 200 },
  { title: 'Serving windows (one per line, HH:MM-HH:MM or HH:MM-close; blank = all day)', key: 'windows' },
  { title: '', key: 'actions', sortable: false, width: 120 },
]

const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()

  return q ? rows.value.filter((r) => r.name.toLowerCase().includes(q)) : rows.value
})

function message(e: any, fallback: string): string {
  const data = e?.response?.data
  if (data?.errors?.windows?.length) return data.errors.windows[0]
  if (data?.errors) return Object.values(data.errors).flat().join(' ')

  return data?.message || fallback
}

async function load() {
  loading.value = true
  error.value = null
  try {
    const res = await api.index()
    rows.value = res.data.body.map((p: any) => ({ ...p, text: p.windows.join('\n') }))
  } catch (e: any) {
    error.value = message(e, 'Could not load products.')
  } finally {
    loading.value = false
  }
}

async function save(row: Row) {
  savingId.value = row.id
  error.value = null
  info.value = null
  try {
    const windows = row.text.split(/\r?\n/).map((l) => l.trim()).filter((l) => l !== '')
    await api.update(row.id, { packing_charge: Number(row.packing_charge) || 0, windows })
    info.value = `Saved ${row.name}.`
    await load()
  } catch (e: any) {
    error.value = `${row.name}: ${message(e, 'Could not save.')}`
  } finally {
    savingId.value = null
  }
}

onMounted(load)
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardTitle>Packing and serving times</VCardTitle>
      <VCardText>
        <p class="mb-2 text-medium-emphasis">
          Packing is added per unit on takeaway orders. The flat packing charge per takeaway bill is set in
          Settings → Point of Sale.
        </p>
        <p class="text-medium-emphasis">
          Serving windows say when a product can be sold. A product with no window is served all day.
          Checkout and the kiosk refuse items outside their window.
        </p>
      </VCardText>
    </VCard>

    <VAlert
      v-if="error"
      class="mb-4"
      closable
      type="error"
      variant="tonal"
      @click:close="error = null"
    >
      {{ error }}
    </VAlert>
    <VAlert
      v-if="info"
      class="mb-4"
      closable
      type="success"
      variant="tonal"
      @click:close="info = null"
    >
      {{ info }}
    </VAlert>

    <VCard>
      <VCardText>
        <VTextField
          v-model="search"
          clearable
          density="compact"
          hide-details
          placeholder="Search products"
          prepend-inner-icon="tabler-search"
          style="max-width: 320px"
        />
      </VCardText>
      <VDataTable
        :headers="headers"
        :items="filtered"
        :loading="loading"
        item-value="id"
      >
        <template #item.takeaway_available="{ item }">
          <VChip
            size="small"
            :color="item.takeaway_available ? 'success' : 'default'"
            variant="tonal"
          >
            {{ item.takeaway_available ? 'Yes' : 'No' }}
          </VChip>
        </template>
        <template #item.packing="{ item }">
          <VTextField
            v-model.number="item.packing_charge"
            density="compact"
            hide-details
            min="0"
            prefix="₹"
            step="0.01"
            type="number"
          />
        </template>
        <template #item.windows="{ item }">
          <VTextarea
            v-model="item.text"
            density="compact"
            hide-details
            placeholder="All day"
            rows="2"
            style="min-width: 260px"
          />
        </template>
        <template #item.actions="{ item }">
          <VBtn
            size="small"
            variant="tonal"
            :loading="savingId === item.id"
            @click="save(item)"
          >
            Save
          </VBtn>
        </template>
      </VDataTable>
    </VCard>
  </div>
</template>
