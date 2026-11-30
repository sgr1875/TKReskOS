<script lang="ts" setup>
import { useRoute } from 'vue-router'
import * as api from '@/modules/hrms/api/hrms.api.ts'

const error = ref<string | null>(null)
const loading = ref(false)
const route = useRoute()
const tab = ref(route.query.tab === 'attendance' ? 'attendance' : 'leave')
const from = ref(new Date().toISOString().slice(0, 8) + '01')
const to = ref(new Date().toISOString().slice(0, 10))
const month = ref(new Date().toISOString().slice(0, 7))
const leaveRows = ref<any[]>([])
const attendanceRows = ref<any[]>([])

function message(e: any, fallback: string) {
  return e?.response?.data?.message || fallback
}

async function runLeave() {
  loading.value = true
  error.value = null
  try {
    leaveRows.value = (await api.leaveReport(from.value, to.value)).data.body
  } catch (e: any) {
    error.value = message(e, 'Could not build the leave report.')
  } finally {
    loading.value = false
  }
}

async function runAttendance() {
  loading.value = true
  error.value = null
  try {
    attendanceRows.value = (await api.attendanceReport(month.value)).data.body
  } catch (e: any) {
    error.value = message(e, 'Could not build the attendance report.')
  } finally {
    loading.value = false
  }
}

const leaveHeaders = [
  { title: 'Employee', key: 'employee' },
  { title: 'Leave type', key: 'leave_type' },
  { title: 'Requests', key: 'requests' },
  { title: 'Approved days', key: 'approved_days' },
  { title: 'Pending days', key: 'pending_days' },
  { title: 'Rejected', key: 'rejected' },
]
const attendanceHeaders = [
  { title: 'Employee', key: 'employee' },
  { title: 'Rostered', key: 'rostered_days' },
  { title: 'Present', key: 'present_days' },
  { title: 'On leave', key: 'leave_days' },
  { title: 'Absent', key: 'absent_days' },
  { title: 'Late', key: 'late_days' },
  { title: 'Worked (h)', key: 'worked_hours' },
  { title: 'Overtime (h)', key: 'overtime_hours' },
]

onMounted(() => { runLeave(); runAttendance() })
</script>

<template>
  <div>
    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>

    <VTabs v-model="tab" class="mb-4">
      <VTab value="leave">Leave report</VTab>
      <VTab value="attendance">Attendance report</VTab>
    </VTabs>

    <VCard v-if="tab === 'leave'">
      <VCardTitle class="d-flex align-center ga-3">
        Leave by request date
        <VSpacer />
        <VTextField v-model="from" density="compact" hide-details type="date" label="From" style="max-width: 170px" />
        <VTextField v-model="to" density="compact" hide-details type="date" label="To" style="max-width: 170px" />
        <VBtn variant="tonal" :loading="loading" @click="runLeave">Run</VBtn>
      </VCardTitle>
      <VDataTable :headers="leaveHeaders" :items="leaveRows" density="compact" :loading="loading">
        <template #no-data>No leave requests in this range.</template>
      </VDataTable>
    </VCard>

    <VCard v-if="tab === 'attendance'">
      <VCardTitle class="d-flex align-center ga-3">
        Attendance for a month
        <VSpacer />
        <VTextField v-model="month" density="compact" hide-details type="month" label="Month" style="max-width: 190px" />
        <VBtn variant="tonal" :loading="loading" @click="runAttendance">Run</VBtn>
      </VCardTitle>
      <p class="px-4 text-medium-emphasis">Absent means a rostered day with no work and no approved leave. Overtime is work beyond the scheduled hours.</p>
      <VDataTable :headers="attendanceHeaders" :items="attendanceRows" density="compact" :loading="loading">
        <template #no-data>No employees.</template>
      </VDataTable>
    </VCard>
  </div>
</template>
