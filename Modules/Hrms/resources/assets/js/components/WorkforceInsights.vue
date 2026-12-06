<script lang="ts" setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import * as api from '@/modules/hrms/api/hrms.api.ts'

const toast = useToast()
const today = () => new Date().toISOString().slice(0, 10)
const date = ref(today())
const data = ref<any>(null)
const loading = ref(false)

// Widgets that start hidden. The rest start visible. The choice is saved in this browser.
const WIDGETS = [
  { key: 'summary', title: 'Attendance and leave figures', default: true },
  { key: 'exceptions', title: 'Exceptions', default: true },
  { key: 'coverage', title: 'Shift coverage', default: true },
  { key: 'trend', title: 'Last 7 days', default: true },
  { key: 'upcoming', title: 'Upcoming leave', default: true },
  { key: 'leave_type', title: 'Approved leave by type', default: true },
  { key: 'active_leave_today', title: 'Active leave today', default: false },
  { key: 'approved_leave', title: 'Approved leave', default: false },
  { key: 'rejected_leave', title: 'Rejected leave', default: false },
  { key: 'leave_records', title: 'Leave records', default: false },
  { key: 'paid_vs_unpaid_leave', title: 'Paid vs unpaid leave', default: false },
  { key: 'pending_overtime', title: 'Pending overtime', default: false },
  { key: 'approved_overtime', title: 'Approved overtime', default: false },
  { key: 'overtime_trend', title: 'Overtime trend', default: false },
  { key: 'overtime_by_department', title: 'Overtime by department', default: false },
  { key: 'attendance_completion', title: 'Attendance completion', default: false },
  { key: 'incomplete_attendance', title: 'Incomplete attendance', default: false },
  { key: 'absence_records', title: 'Absence records', default: false },
  { key: 'attendance_by_department', title: 'Attendance by department', default: false },
]
const STORAGE = 'hrms.dashboard.widgets.v1'

function loadEnabled(): Record<string, boolean> {
  const base: Record<string, boolean> = Object.fromEntries(WIDGETS.map(x => [x.key, x.default]))
  try {
    return { ...base, ...JSON.parse(localStorage.getItem(STORAGE) || '{}') }
  } catch {
    return base
  }
}
const enabled = ref<Record<string, boolean>>(loadEnabled())
const chooserOpen = ref(false)
watch(enabled, v => localStorage.setItem(STORAGE, JSON.stringify(v)), { deep: true })
const on = (key: string) => !!enabled.value[key]

const w = computed(() => data.value?.widgets ?? {})
const anyHiddenOn = computed(() => ['active_leave_today', 'approved_leave', 'rejected_leave', 'leave_records', 'paid_vs_unpaid_leave', 'pending_overtime', 'approved_overtime', 'attendance_completion', 'absence_records'].some(on))
const anyHiddenTables = computed(() => ['incomplete_attendance', 'attendance_by_department', 'overtime_by_department', 'overtime_trend'].some(on))

async function load() {
  loading.value = true
  try {
    data.value = (await api.workforceInsights({ date: date.value })).data.body
  } catch (e: any) {
    toast.error(e?.response?.data?.message || 'Could not load attendance insights.')
  } finally {
    loading.value = false
  }
}

watch(date, load)
onMounted(load)
</script>

<template>
  <div class="mb-6">
    <div class="d-flex align-center justify-space-between mb-3 flex-wrap gap-2">
      <h5 class="text-h5">Attendance and leave</h5>
      <div class="d-flex gap-2 align-center">
        <VTextField v-model="date" type="date" density="compact" hide-details style="max-width: 175px" />
        <VBtn variant="tonal" size="small" :loading="loading" @click="load">Refresh</VBtn>
        <VBtn variant="tonal" size="small" @click="chooserOpen = true">Widgets</VBtn>
      </div>
    </div>

    <template v-if="data">
      <VRow v-if="on('summary')">
        <VCol cols="6" md="3" lg="2"><VCard><VCardText>
          <div class="text-caption">Present</div><div class="text-h5">{{ data.today.present }} / {{ data.today.total }}</div>
          <div class="text-caption text-medium-emphasis">{{ data.today.present - data.today.late }} on time</div>
        </VCardText></VCard></VCol>
        <VCol cols="6" md="3" lg="2"><VCard><VCardText>
          <div class="text-caption">Late</div><div class="text-h5" :class="data.today.late ? 'text-warning' : ''">{{ data.today.late }}</div>
        </VCardText></VCard></VCol>
        <VCol cols="6" md="3" lg="2"><VCard><VCardText>
          <div class="text-caption">Absent</div><div class="text-h5" :class="data.today.absent ? 'text-error' : ''">{{ data.today.absent }}</div>
        </VCardText></VCard></VCol>
        <VCol cols="6" md="3" lg="2"><VCard><VCardText>
          <div class="text-caption">On leave</div><div class="text-h5">{{ data.today.on_leave }}</div>
        </VCardText></VCard></VCol>
        <VCol cols="6" md="3" lg="2"><VCard><VCardText>
          <div class="text-caption">Overtime (approved, last 7 days)</div><div class="text-h5">{{ data.today.overtime_hours }} h</div>
        </VCardText></VCard></VCol>
        <VCol cols="6" md="3" lg="2"><VCard><VCardText>
          <div class="text-caption">Leave awaiting decision</div><div class="text-h5">{{ data.today.pending_leave }}</div>
        </VCardText></VCard></VCol>
      </VRow>

      <VRow class="mt-1">
        <VCol v-if="on('exceptions')" cols="12" md="6">
          <VCard>
            <VCardTitle>Exceptions on {{ data.date }}</VCardTitle>
            <VDataTable
              :headers="[{ title: 'Employee', key: 'employee' }, { title: 'Shift', key: 'shift' }, { title: 'Status', key: 'status' }]"
              :items="data.exceptions" density="compact" items-per-page="10"
            >
              <template #item.status="{ item }"><VChip size="small" :color="item.severity === 'high' ? 'error' : 'warning'">{{ item.status }}</VChip></template>
              <template #no-data><div class="pa-3 text-medium-emphasis">No absences or late arrivals.</div></template>
            </VDataTable>
          </VCard>
        </VCol>
        <VCol v-if="on('coverage')" cols="12" md="6">
          <VCard>
            <VCardTitle>Shift coverage on {{ data.date }}</VCardTitle>
            <VCardText>
              <div v-if="!data.shift_coverage.length" class="text-medium-emphasis">No shifts scheduled.</div>
              <div v-for="s in data.shift_coverage" :key="s.shift + s.start" class="mb-3">
                <div class="d-flex justify-space-between text-body-2">
                  <span>{{ s.shift }} ({{ s.start }})</span><span>{{ s.covered }} of {{ s.scheduled }} clocked in</span>
                </div>
                <VProgressLinear :model-value="s.coverage" :color="s.coverage >= 90 ? 'success' : 'warning'" height="8" rounded />
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>

      <VRow class="mt-1">
        <VCol v-if="on('trend')" cols="12" md="6">
          <VCard>
            <VCardTitle>Last 7 days</VCardTitle>
            <VDataTable
              :headers="[{ title: 'Day', key: 'date' }, { title: 'Present', key: 'present' }, { title: 'Late', key: 'late' }, { title: 'Absent', key: 'absent' }, { title: 'On leave', key: 'on_leave' }]"
              :items="data.trend" density="compact" hide-default-footer
            />
          </VCard>
        </VCol>
        <VCol v-if="on('upcoming')" cols="12" md="6">
          <VCard>
            <VCardTitle>Upcoming leave (next 7 days)</VCardTitle>
            <VDataTable
              :headers="[{ title: 'Employee', key: 'employee' }, { title: 'Type', key: 'leave_type' }, { title: 'Dates', key: 'dates', sortable: false }, { title: 'Days', key: 'days' }]"
              :items="data.upcoming_leave" density="compact"
            >
              <template #item.dates="{ item }">{{ item.start_date }} to {{ item.end_date }}</template>
              <template #no-data><div class="pa-3 text-medium-emphasis">No approved leave starts in the next 7 days.</div></template>
            </VDataTable>
          </VCard>
        </VCol>
      </VRow>

      <VCard v-if="on('leave_type')" class="mt-1">
        <VCardTitle>Approved leave by type (leave starting in the last 7 days)</VCardTitle>
        <VDataTable
          :headers="[{ title: 'Leave type', key: 'leave_type' }, { title: 'Requests', key: 'requests' }, { title: 'Days', key: 'days' }]"
          :items="data.leave_by_type" density="compact" hide-default-footer
        >
          <template #no-data><div class="pa-3 text-medium-emphasis">No approved leave in this period.</div></template>
        </VDataTable>
      </VCard>

      <!-- Widgets that are hidden by default -->
      <VRow v-if="anyHiddenOn" class="mt-1">
        <VCol v-if="on('active_leave_today')" cols="6" md="3" lg="2"><VCard><VCardText>
          <div class="text-caption">Active leave today</div><div class="text-h5">{{ w.active_leave_today.count }}</div>
          <div v-for="p in w.active_leave_today.people" :key="p.employee" class="text-caption text-medium-emphasis">{{ p.employee }} · {{ p.leave_type }}</div>
        </VCardText></VCard></VCol>
        <VCol v-if="on('approved_leave')" cols="6" md="3" lg="2"><VCard><VCardText>
          <div class="text-caption">Approved leave (last 7 days)</div><div class="text-h5">{{ w.leave_requests.approved }}</div>
          <div class="text-caption text-medium-emphasis">{{ w.leave_requests.approved_days }} days</div>
        </VCardText></VCard></VCol>
        <VCol v-if="on('rejected_leave')" cols="6" md="3" lg="2"><VCard><VCardText>
          <div class="text-caption">Rejected leave (last 7 days)</div><div class="text-h5">{{ w.leave_requests.rejected }}</div>
        </VCardText></VCard></VCol>
        <VCol v-if="on('leave_records')" cols="6" md="3" lg="2"><VCard><VCardText>
          <div class="text-caption">Leave records (all statuses, last 7 days)</div><div class="text-h5">{{ w.leave_requests.all }}</div>
        </VCardText></VCard></VCol>
        <VCol v-if="on('paid_vs_unpaid_leave')" cols="6" md="3" lg="2"><VCard><VCardText>
          <div class="text-caption">Approved leave days, paid / unpaid</div><div class="text-h5">{{ w.paid_vs_unpaid_leave.paid }} / {{ w.paid_vs_unpaid_leave.unpaid }}</div>
        </VCardText></VCard></VCol>
        <VCol v-if="on('pending_overtime')" cols="6" md="3" lg="2"><VCard><VCardText>
          <div class="text-caption">Pending overtime requests</div><div class="text-h5">{{ w.overtime.pending }}</div>
        </VCardText></VCard></VCol>
        <VCol v-if="on('approved_overtime')" cols="6" md="3" lg="2"><VCard><VCardText>
          <div class="text-caption">Approved overtime (last 7 days)</div><div class="text-h5">{{ w.overtime.approved_hours }} h</div>
        </VCardText></VCard></VCol>
        <VCol v-if="on('attendance_completion')" cols="6" md="3" lg="2"><VCard><VCardText>
          <div class="text-caption">Attendance completion (last 7 days)</div>
          <div class="text-h5">{{ w.attendance_completion.percent === null ? '—' : w.attendance_completion.percent + '%' }}</div>
          <div class="text-caption text-medium-emphasis">{{ w.attendance_completion.completed }} of {{ w.attendance_completion.records }} records clocked out</div>
        </VCardText></VCard></VCol>
        <VCol v-if="on('absence_records')" cols="6" md="3" lg="2"><VCard><VCardText>
          <div class="text-caption">Absence days (last 7 days)</div><div class="text-h5" :class="w.absence_days ? 'text-error' : ''">{{ w.absence_days }}</div>
        </VCardText></VCard></VCol>
      </VRow>

      <VRow v-if="anyHiddenTables" class="mt-1">
        <VCol v-if="on('incomplete_attendance')" cols="12" md="6">
          <VCard>
            <VCardTitle>Incomplete attendance (clocked in, no clock-out)</VCardTitle>
            <VDataTable :headers="[{ title: 'Employee', key: 'employee' }, { title: 'Date', key: 'work_date' }, { title: 'Clocked in', key: 'clock_in_at' }]" :items="w.incomplete_attendance" density="compact">
              <template #no-data><div class="pa-3 text-medium-emphasis">Every clock-in has a clock-out.</div></template>
            </VDataTable>
          </VCard>
        </VCol>
        <VCol v-if="on('attendance_by_department')" cols="12" md="6">
          <VCard>
            <VCardTitle>Attendance by department on {{ data.date }}</VCardTitle>
            <VDataTable :headers="[{ title: 'Department', key: 'department' }, { title: 'Present', key: 'present' }, { title: 'Absent', key: 'absent' }]" :items="w.attendance_by_department" density="compact" hide-default-footer>
              <template #no-data><div class="pa-3 text-medium-emphasis">No scheduled staff on this day.</div></template>
            </VDataTable>
          </VCard>
        </VCol>
        <VCol v-if="on('overtime_by_department')" cols="12" md="6">
          <VCard>
            <VCardTitle>Overtime by department (approved, last 7 days)</VCardTitle>
            <VDataTable :headers="[{ title: 'Department', key: 'department' }, { title: 'Hours', key: 'hours' }]" :items="w.overtime_by_department" density="compact" hide-default-footer>
              <template #no-data><div class="pa-3 text-medium-emphasis">No approved overtime.</div></template>
            </VDataTable>
          </VCard>
        </VCol>
        <VCol v-if="on('overtime_trend')" cols="12" md="6">
          <VCard>
            <VCardTitle>Overtime trend (approved hours by day)</VCardTitle>
            <VDataTable :headers="[{ title: 'Day', key: 'date' }, { title: 'Hours', key: 'hours' }]" :items="w.overtime_trend" density="compact" hide-default-footer>
              <template #no-data><div class="pa-3 text-medium-emphasis">No approved overtime in the last 7 days.</div></template>
            </VDataTable>
          </VCard>
        </VCol>
      </VRow>
    </template>
    <div v-else class="text-medium-emphasis">Loading attendance…</div>

    <VDialog v-model="chooserOpen" max-width="520">
      <VCard>
        <VCardTitle>Choose widgets</VCardTitle>
        <VCardText>
          <VCheckbox v-for="item in WIDGETS" :key="item.key" v-model="enabled[item.key]" :label="item.title" density="compact" hide-details />
        </VCardText>
        <VCardActions>
          <VBtn variant="text" @click="enabled = Object.fromEntries(WIDGETS.map(x => [x.key, x.default]))">Reset</VBtn>
          <VSpacer />
          <VBtn color="primary" @click="chooserOpen = false">Done</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
