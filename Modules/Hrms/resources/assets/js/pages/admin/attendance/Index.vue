<script lang="ts" setup>
import * as api from '@/modules/hrms/api/hrms.api.ts'

const error = ref<string | null>(null)
const info = ref<string | null>(null)
const employees = ref<any[]>([])
const attendance = ref<any[]>([])
const workDate = ref(new Date().toISOString().slice(0, 10))
const entry = reactive({ employee_id: null as number | null, work_date: workDate.value, clock_in: '', clock_out: '', note: '' })

const employeeItems = computed(() => employees.value.map((e: any) => ({ title: `${e.name} (${e.employee_code})`, value: e.id })))

function message(e: any, fallback: string) {
  const d = e?.response?.data
  if (d?.errors) return Object.values(d.errors).flat().join(' ')

  return d?.message || fallback
}

async function load() {
  error.value = null
  try {
    employees.value = (await api.employees()).data.body
  } catch (e: any) {
    error.value = message(e, 'Could not load employees.')
  }
}

// Location is sent with each punch so geofences can check it. Null when the browser refuses or times out;
// the server then says whether a location was needed.
function currentPosition(): Promise<{ latitude: number; longitude: number } | null> {
  if (!navigator.geolocation) return Promise.resolve(null)

  return new Promise((resolve) => {
    navigator.geolocation.getCurrentPosition(
      (pos) => resolve({ latitude: pos.coords.latitude, longitude: pos.coords.longitude }),
      () => resolve(null),
      { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 },
    )
  })
}

async function clock(direction: 'in' | 'out') {
  if (!entry.employee_id) return
  try {
    await api.clock(entry.employee_id, direction, await currentPosition())
    info.value = `Clocked ${direction} now.`
  } catch (e: any) {
    error.value = message(e, 'Could not clock.')
  }
}

async function save() {
  try {
    await api.recordAttendance({
      employee_id: entry.employee_id,
      work_date: entry.work_date,
      clock_in: entry.clock_in ? `${entry.work_date} ${entry.clock_in}` : null,
      clock_out: entry.clock_out ? `${entry.work_date} ${entry.clock_out}` : null,
      note: entry.note || null,
    })
    info.value = 'Attendance saved.'
  } catch (e: any) {
    error.value = message(e, 'Could not save attendance.')
  }
}

onMounted(load)
</script>

<template>
  <div>
    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VAlert v-if="info" class="mb-4" closable type="success" variant="tonal" @click:close="info = null">{{ info }}</VAlert>

    <VRow>
      <VCol cols="12" md="6">
        <VCard class="mb-4">
          <VCardTitle>Time clock</VCardTitle>
          <VCardText>
            <VSelect v-model="entry.employee_id" :items="employeeItems" label="Employee" />
            <div class="d-flex ga-3">
              <VBtn color="success" :disabled="!entry.employee_id" prepend-icon="tabler-login" @click="clock('in')">Clock in</VBtn>
              <VBtn color="warning" :disabled="!entry.employee_id" prepend-icon="tabler-logout" @click="clock('out')">Clock out</VBtn>
            </div>
            <p class="text-medium-emphasis mt-3">One session per day. Hours are calculated from the rostered shift, less its break.</p>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" md="6">
        <VCard>
          <VCardTitle>Manual entry or correction</VCardTitle>
          <VCardText>
            <VSelect v-model="entry.employee_id" :items="employeeItems" label="Employee" />
            <VTextField v-model="entry.work_date" label="Date" type="date" />
            <VRow>
              <VCol cols="6"><VTextField v-model="entry.clock_in" label="Clock in" type="time" /></VCol>
              <VCol cols="6"><VTextField v-model="entry.clock_out" label="Clock out" type="time" /></VCol>
            </VRow>
            <VTextField v-model="entry.note" label="Note (reason for correction)" />
            <VBtn color="primary" block :disabled="!entry.employee_id" @click="save">Save for this day</VBtn>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
