<script lang="ts" setup>
import * as api from '@/modules/hrms/api/hrms.api.ts'

const loading = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const info = ref<string | null>(null)
const grace = ref(0)

async function load() {
  loading.value = true
  error.value = null
  try {
    grace.value = (await api.attendancePolicy()).data.body.grace_minutes
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not load the policy.'
  } finally {
    loading.value = false
  }
}

async function save() {
  saving.value = true
  error.value = null
  try {
    grace.value = (await api.saveAttendancePolicy(Number(grace.value))).data.body.grace_minutes
    info.value = 'Policy saved.'
  } catch (e: any) {
    const d = e?.response?.data
    error.value = d?.errors ? Object.values(d.errors).flat().join(' ') : d?.message || 'Could not save the policy.'
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardTitle>Attendance policy</VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis mb-4">
          A clock-in later than the shift start plus the grace minutes counts as a late day in the attendance report.
          Payroll and overtime are not changed by this setting.
        </p>
        <VTextField v-model.number="grace" label="Late grace (minutes)" type="number" min="0" max="240" style="max-width: 260px" />
        <VBtn color="primary" :loading="saving" :disabled="loading" @click="save">Save policy</VBtn>
      </VCardText>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VAlert v-if="info" class="mb-4" closable type="success" variant="tonal" @click:close="info = null">{{ info }}</VAlert>
  </div>
</template>
