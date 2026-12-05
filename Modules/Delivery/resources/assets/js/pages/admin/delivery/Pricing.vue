<script lang="ts" setup>
import { onMounted, ref } from 'vue'
import { useToast } from 'vue-toastification'
import {
  deleteSurcharge, deleteZone, getFirstBranchId, listSurcharges, listZones, saveSurcharge, saveZone,
} from '@/modules/delivery/api/delivery.api.ts'

const toast = useToast()
const branchId = ref(0)
const zones = ref<any[]>([])
const surcharges = ref<any[]>([])

const dayItems = [
  { title: 'Sun', value: 0 }, { title: 'Mon', value: 1 }, { title: 'Tue', value: 2 }, { title: 'Wed', value: 3 },
  { title: 'Thu', value: 4 }, { title: 'Fri', value: 5 }, { title: 'Sat', value: 6 },
]

const blankZone = () => ({ id: null as number | null, name: '', type: 'radius', center_lat: null as number | null, center_lng: null as number | null, radius_km: 3, polygonText: '', fee: 0, is_active: true })
const zoneDialog = ref(false)
const zoneForm = ref(blankZone())

const blankRule = () => ({ id: null as number | null, name: '', weekdays: [5, 6], start_time: '19:00', end_time: '22:00', type: 'fixed', amount: 10, is_active: true })
const ruleDialog = ref(false)
const ruleForm = ref(blankRule())

async function load() {
  if (!branchId.value) return
  zones.value = await listZones(branchId.value)
  surcharges.value = await listSurcharges(branchId.value)
}

function parsePolygon(text: string): number[][] {
  return text.split('\n').map(l => l.trim()).filter(Boolean).map(l => {
    const [lat, lng] = l.split(',').map(x => Number(x.trim()))
    return [lat, lng]
  })
}

function openZone(z?: any) {
  zoneForm.value = z
    ? { id: z.id, name: z.name, type: z.type, center_lat: z.center_lat, center_lng: z.center_lng, radius_km: z.radius_km, polygonText: (z.polygon || []).map((p: number[]) => `${p[0]},${p[1]}`).join('\n'), fee: Number(z.fee), is_active: !!z.is_active }
    : blankZone()
  zoneDialog.value = true
}

async function submitZone() {
  const f = zoneForm.value
  const payload: Record<string, unknown> = { branch_id: branchId.value, name: f.name, type: f.type, fee: Number(f.fee), is_active: f.is_active }
  if (f.type === 'radius') Object.assign(payload, { center_lat: Number(f.center_lat), center_lng: Number(f.center_lng), radius_km: Number(f.radius_km) })
  else payload.polygon = parsePolygon(f.polygonText)
  try {
    await saveZone(f.id, payload)
    toast.success('Zone saved.')
    zoneDialog.value = false
    await load()
  } catch (e: any) {
    toast.error(e?.response?.data?.message || 'Could not save the zone.')
  }
}

async function removeZone(z: any) {
  if (!window.confirm(`Delete zone "${z.name}"?`)) return
  await deleteZone(z.id)
  await load()
}

function openRule(r?: any) {
  ruleForm.value = r ? { id: r.id, name: r.name, weekdays: [...r.weekdays], start_time: r.start_time, end_time: r.end_time, type: r.type, amount: Number(r.amount), is_active: !!r.is_active } : blankRule()
  ruleDialog.value = true
}

async function submitRule() {
  const f = ruleForm.value
  try {
    await saveSurcharge(f.id, { branch_id: branchId.value, name: f.name, weekdays: f.weekdays, start_time: f.start_time, end_time: f.end_time, type: f.type, amount: Number(f.amount), is_active: f.is_active })
    toast.success('Peak surcharge saved.')
    ruleDialog.value = false
    await load()
  } catch (e: any) {
    toast.error(e?.response?.data?.message || 'Could not save the surcharge.')
  }
}

async function removeRule(r: any) {
  if (!window.confirm(`Delete surcharge "${r.name}"?`)) return
  await deleteSurcharge(r.id)
  await load()
}

const dayNames = (days: number[]) => days.map(d => dayItems.find(x => x.value === d)?.title).join(', ')

onMounted(async () => {
  branchId.value = await getFirstBranchId()
  await load()
})
</script>

<template>
  <div>
    <h4 class="text-h4 mb-4">Zones and peak pricing</h4>
    <VAlert type="info" variant="tonal" class="mb-4">
      When a zone is active, customers are only delivered inside an active zone and the zone fee is charged instead of the distance or pincode fee.
      Peak surcharges are added to any deliverable fee during their time window.
    </VAlert>

    <VCard class="mb-6">
      <VCardTitle class="d-flex justify-space-between align-center">
        <span>Service zones</span>
        <VBtn color="primary" size="small" @click="openZone()">Add zone</VBtn>
      </VCardTitle>
      <VDataTable
        :headers="[{ title: 'Name', key: 'name' }, { title: 'Type', key: 'type' }, { title: 'Area', key: 'area', sortable: false }, { title: 'Fee', key: 'fee' }, { title: 'Active', key: 'is_active' }, { title: '', key: 'actions', sortable: false, align: 'end' }]"
        :items="zones" item-value="id" density="comfortable"
      >
        <template #item.area="{ item }">{{ item.type === 'radius' ? `${item.radius_km} km around ${item.center_lat}, ${item.center_lng}` : `polygon, ${item.polygon?.length || 0} points` }}</template>
        <template #item.fee="{ item }">Rs {{ Number(item.fee).toFixed(2) }}</template>
        <template #item.is_active="{ item }"><VChip size="small" :color="item.is_active ? 'success' : 'default'">{{ item.is_active ? 'Yes' : 'No' }}</VChip></template>
        <template #item.actions="{ item }">
          <VBtn size="small" variant="text" @click="openZone(item)">Edit</VBtn>
          <VBtn size="small" variant="text" color="error" @click="removeZone(item)">Delete</VBtn>
        </template>
        <template #no-data><div class="pa-4 text-medium-emphasis">No zones. Distance or pincode pricing applies.</div></template>
      </VDataTable>
    </VCard>

    <VCard>
      <VCardTitle class="d-flex justify-space-between align-center">
        <span>Peak surcharges</span>
        <VBtn color="primary" size="small" @click="openRule()">Add surcharge</VBtn>
      </VCardTitle>
      <VDataTable
        :headers="[{ title: 'Name', key: 'name' }, { title: 'Days', key: 'days', sortable: false }, { title: 'Time', key: 'time', sortable: false }, { title: 'Amount', key: 'amount' }, { title: 'Active', key: 'is_active' }, { title: '', key: 'actions', sortable: false, align: 'end' }]"
        :items="surcharges" item-value="id" density="comfortable"
      >
        <template #item.days="{ item }">{{ dayNames(item.weekdays) }}</template>
        <template #item.time="{ item }">{{ item.start_time }} – {{ item.end_time }}<span v-if="item.start_time > item.end_time" class="text-caption"> (overnight)</span></template>
        <template #item.amount="{ item }">{{ item.type === 'percent' ? `${Number(item.amount)}%` : `Rs ${Number(item.amount).toFixed(2)}` }}</template>
        <template #item.is_active="{ item }"><VChip size="small" :color="item.is_active ? 'success' : 'default'">{{ item.is_active ? 'Yes' : 'No' }}</VChip></template>
        <template #item.actions="{ item }">
          <VBtn size="small" variant="text" @click="openRule(item)">Edit</VBtn>
          <VBtn size="small" variant="text" color="error" @click="removeRule(item)">Delete</VBtn>
        </template>
        <template #no-data><div class="pa-4 text-medium-emphasis">No peak surcharges.</div></template>
      </VDataTable>
    </VCard>

    <VDialog v-model="zoneDialog" max-width="620">
      <VCard>
        <VCardTitle>{{ zoneForm.id ? 'Edit zone' : 'New zone' }}</VCardTitle>
        <VCardText>
          <VRow>
            <VCol cols="12" md="6"><VTextField v-model="zoneForm.name" label="Zone name" /></VCol>
            <VCol cols="12" md="6"><VSelect v-model="zoneForm.type" :items="[{ title: 'Radius around a point', value: 'radius' }, { title: 'Polygon (drawn points)', value: 'polygon' }]" item-title="title" item-value="value" label="Shape" /></VCol>
            <template v-if="zoneForm.type === 'radius'">
              <VCol cols="12" md="4"><VTextField v-model.number="zoneForm.center_lat" type="number" step="0.0000001" label="Centre latitude" /></VCol>
              <VCol cols="12" md="4"><VTextField v-model.number="zoneForm.center_lng" type="number" step="0.0000001" label="Centre longitude" /></VCol>
              <VCol cols="12" md="4"><VTextField v-model.number="zoneForm.radius_km" type="number" min="0.1" step="0.1" label="Radius (km)" /></VCol>
            </template>
            <VCol v-else cols="12">
              <VTextarea v-model="zoneForm.polygonText" rows="6" label="Corner points, one 'latitude,longitude' per line (at least 3)" />
            </VCol>
            <VCol cols="12" md="6"><VTextField v-model.number="zoneForm.fee" type="number" min="0" label="Delivery fee in this zone (Rs)" /></VCol>
            <VCol cols="12" md="6"><VSelect v-model="zoneForm.is_active" :items="[{ title: 'Active', value: true }, { title: 'Off', value: false }]" item-title="title" item-value="value" label="Status" /></VCol>
          </VRow>
        </VCardText>
        <VCardActions><VSpacer /><VBtn variant="text" @click="zoneDialog = false">Cancel</VBtn><VBtn color="primary" @click="submitZone">Save zone</VBtn></VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="ruleDialog" max-width="620">
      <VCard>
        <VCardTitle>{{ ruleForm.id ? 'Edit peak surcharge' : 'New peak surcharge' }}</VCardTitle>
        <VCardText>
          <VRow>
            <VCol cols="12"><VTextField v-model="ruleForm.name" label="Name (e.g. Friday dinner rush)" /></VCol>
            <VCol cols="12"><VSelect v-model="ruleForm.weekdays" :items="dayItems" item-title="title" item-value="value" multiple chips label="Days" /></VCol>
            <VCol cols="12" md="6"><VTextField v-model="ruleForm.start_time" type="time" label="From" /></VCol>
            <VCol cols="12" md="6"><VTextField v-model="ruleForm.end_time" type="time" label="Until" hint="Earlier than 'From' means it runs past midnight" persistent-hint /></VCol>
            <VCol cols="12" md="6"><VSelect v-model="ruleForm.type" :items="[{ title: 'Fixed Rs', value: 'fixed' }, { title: 'Percent of fee', value: 'percent' }]" item-title="title" item-value="value" label="Type" /></VCol>
            <VCol cols="12" md="6"><VTextField v-model.number="ruleForm.amount" type="number" min="0" label="Amount" /></VCol>
            <VCol cols="12"><VSelect v-model="ruleForm.is_active" :items="[{ title: 'Active', value: true }, { title: 'Off', value: false }]" item-title="title" item-value="value" label="Status" /></VCol>
          </VRow>
        </VCardText>
        <VCardActions><VSpacer /><VBtn variant="text" @click="ruleDialog = false">Cancel</VBtn><VBtn color="primary" @click="submitRule">Save</VBtn></VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
