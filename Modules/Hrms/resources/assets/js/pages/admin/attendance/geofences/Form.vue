<script lang="ts" setup>
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { useRoute, useRouter } from 'vue-router'
import * as api from '@/modules/hrms/api/hrms.api.ts'

const route = useRoute()
const router = useRouter()
const editingId = computed(() => (route.params.id ? Number(route.params.id) : null))

const loading = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const branches = ref<{ id: number; name: string }[]>([])
const mapEl = ref<HTMLElement | null>(null)
const locating = ref(false)

const INDIA: [number, number] = [20.5937, 78.9629]

const form = reactive({
  name: '', branch_id: null as number | null, is_active: true,
  scope_type: 'global', priority: 100,
  active_days: [] as number[], on_violation: 'reject', grace_distance_m: 5, min_accuracy_m: 30, block_mock_location: false,
  latitude: null as number | null, longitude: null as number | null, radius_m: 50,
})

const scopeItems = [{ title: 'Global', value: 'global' }, { title: 'Branch', value: 'branch' }]
const violationItems = [{ title: 'Reject', value: 'reject' }, { title: 'Flag only', value: 'flag' }]
const dayItems = [
  { title: 'Mon', value: 1 }, { title: 'Tue', value: 2 }, { title: 'Wed', value: 3 }, { title: 'Thu', value: 4 },
  { title: 'Fri', value: 5 }, { title: 'Sat', value: 6 }, { title: 'Sun', value: 7 },
]
const branchItems = computed(() => [{ title: 'No branch', value: null }, ...branches.value.map((b) => ({ title: b.name, value: b.id }))])

function message(e: any, fallback: string) {
  const d = e?.response?.data
  if (d?.errors) return Object.values(d.errors).flat().join(' ')

  return d?.message || fallback
}

// ---- map -------------------------------------------------------------------------------------
let map: L.Map | null = null
let circle: L.Circle | null = null
let pin: L.CircleMarker | null = null

function draw() {
  if (!map) return
  const hasPoint = form.latitude !== null && form.longitude !== null
  if (circle) { circle.remove(); circle = null }
  if (pin) { pin.remove(); pin = null }
  if (!hasPoint) return
  const at: L.LatLngExpression = [Number(form.latitude), Number(form.longitude)]
  circle = L.circle(at, { radius: Number(form.radius_m) || 1, color: '#E8590C', fillColor: '#E8590C', fillOpacity: 0.15, weight: 2 }).addTo(map)
  pin = L.circleMarker(at, { radius: 7, color: '#E8590C', fillColor: '#E8590C', fillOpacity: 1 }).addTo(map)
}

function setPoint(lat: number, lng: number) {
  form.latitude = Number(lat.toFixed(7))
  form.longitude = Number(lng.toFixed(7))
}

function useMyLocation() {
  if (!navigator.geolocation) {
    error.value = 'This browser cannot read location.'

    return
  }
  locating.value = true
  navigator.geolocation.getCurrentPosition(
    (pos) => { setPoint(pos.coords.latitude, pos.coords.longitude); locating.value = false; map?.setView([pos.coords.latitude, pos.coords.longitude], 17) },
    () => { error.value = 'Location was not shared. Click the map or type the coordinates.'; locating.value = false },
    { enableHighAccuracy: true, timeout: 10000 },
  )
}

onMounted(async () => {
  loading.value = true
  try {
    branches.value = (await api.branches()).data.body
    if (editingId.value) {
      const row = (await api.geofences()).data.body.find((g: any) => g.id === editingId.value)
      if (!row) {
        error.value = 'Geofence not found.'
      } else {
        Object.assign(form, {
          ...row, active_days: row.active_days ?? [], is_active: !!row.is_active, block_mock_location: !!row.block_mock_location,
        })
      }
    }
  } catch (e: any) {
    error.value = message(e, 'Could not load the geofence.')
  } finally {
    loading.value = false
  }

  const hasPoint = form.latitude !== null && form.longitude !== null
  map = L.map(mapEl.value as HTMLElement).setView(hasPoint ? [Number(form.latitude), Number(form.longitude)] : INDIA, hasPoint ? 17 : 5)
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap contributors',
    maxZoom: 19,
  }).addTo(map)
  map.on('click', (e: L.LeafletMouseEvent) => setPoint(e.latlng.lat, e.latlng.lng))
  draw()
})

watch(() => [form.latitude, form.longitude, form.radius_m], draw)
onBeforeUnmount(() => { map?.remove(); map = null })

async function save() {
  saving.value = true
  error.value = null
  try {
    const payload = {
      ...form,
      branch_id: form.branch_id,
      active_days: form.active_days.length ? form.active_days : null,
    }
    await api.saveGeofence(editingId.value, payload)
    router.push({ name: 'admin.hrms.attendance-geofences' })
  } catch (e: any) {
    error.value = message(e, 'Could not save the geofence.')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div>
    <div class="d-flex align-center mb-4 ga-3 flex-wrap">
      <VBtn variant="text" prepend-icon="tabler-arrow-left" :to="{ name: 'admin.hrms.attendance-geofences' }">Geofences</VBtn>
      <h2 class="text-h5">{{ editingId ? 'Edit geofence' : 'New geofence' }}</h2>
      <VSpacer />
      <VBtn variant="outlined" :to="{ name: 'admin.hrms.attendance-geofences' }">Cancel</VBtn>
      <VBtn color="primary" prepend-icon="tabler-plus" :loading="saving" :disabled="loading || !form.name || form.latitude === null || form.longitude === null" @click="save">
        {{ editingId ? 'Save' : 'Create' }}
      </VBtn>
    </div>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>

    <VRow>
      <VCol cols="12" md="7">
        <VCard class="mb-4">
          <VCardTitle>Attendance geofence information</VCardTitle>
          <VCardText>
            <VRow>
              <VCol cols="12" md="6"><VSelect v-model="form.branch_id" :items="branchItems" label="Branch" /></VCol>
              <VCol cols="12" md="6"><VTextField v-model="form.name" label="Name (English)" /></VCol>
            </VRow>
            <VCheckbox v-model="form.is_active" label="Active" />
          </VCardText>
        </VCard>

        <VCard class="mb-4">
          <VCardTitle>Scope and applicability</VCardTitle>
          <VCardText>
            <VRow>
              <VCol cols="12" md="6"><VSelect v-model="form.scope_type" :items="scopeItems" label="Scope type" /></VCol>
              <VCol cols="12" md="6"><VTextField v-model.number="form.priority" label="Priority (lower is checked first)" type="number" min="1" max="999" /></VCol>
            </VRow>
            <p class="text-medium-emphasis text-body-2">
              A branch scope stores the branch with the fence. Employees are not yet linked to branches, so a branch fence applies to everyone like a global one.
            </p>
          </VCardText>
        </VCard>

        <VCard>
          <VCardTitle>Geofence rules</VCardTitle>
          <VCardText>
            <VRow>
              <VCol cols="12" md="6">
                <VSelect v-model="form.active_days" :items="dayItems" label="Active days" multiple chips closable-chips hint="Leave empty for every day" persistent-hint />
              </VCol>
              <VCol cols="12" md="6"><VSelect v-model="form.on_violation" :items="violationItems" label="On violation" /></VCol>
              <VCol cols="12" md="6"><VTextField v-model.number="form.grace_distance_m" label="Grace distance (metres)" type="number" min="0" max="500" /></VCol>
              <VCol cols="12" md="6"><VTextField v-model.number="form.min_accuracy_m" label="Min GPS accuracy (metres)" type="number" min="0" max="500" /></VCol>
            </VRow>
            <VCheckbox v-model="form.block_mock_location">
              <template #label>
                <span>Block mock location <span class="text-medium-emphasis text-body-2">(saved, not enforced yet: browsers cannot detect mock GPS)</span></span>
              </template>
            </VCheckbox>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="5">
        <VCard>
          <VCardTitle>Location</VCardTitle>
          <VCardText>
            <div ref="mapEl" style="height: 360px; border-radius: 8px; overflow: hidden" />
            <p class="text-medium-emphasis text-body-2 mt-2">Click the map to place the centre. The circle is the allowed radius.</p>
            <VRow>
              <VCol cols="6"><VTextField v-model.number="form.latitude" label="Latitude" type="number" step="0.0000001" /></VCol>
              <VCol cols="6"><VTextField v-model.number="form.longitude" label="Longitude" type="number" step="0.0000001" /></VCol>
            </VRow>
            <VTextField v-model.number="form.radius_m" label="Radius (metres)" type="number" min="10" max="5000" />
            <VBtn variant="tonal" size="small" :loading="locating" prepend-icon="tabler-current-location" @click="useMyLocation">Use my location</VBtn>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
