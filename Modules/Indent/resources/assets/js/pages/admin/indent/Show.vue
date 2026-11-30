<script lang="ts" setup>
import * as api from '@/modules/indent/api/indent.api.ts'
import { formatIndentDate, formatIndentDateTime } from '@/modules/indent/utils/formatDate.ts'

const route = useRoute()
const id = Number(route.params.id)

const loading = ref(false)
const busy = ref(false)
const error = ref<string | null>(null)
const success = ref<string | null>(null)
const record = ref<any>(null)
const remarks = ref('')
const approvedQty = reactive<Record<number, string>>({})

const decisionLabel = computed(() => (record.value?.current_level === 1 ? 'Department head' : 'Store manager'))

function message(e: any, fallback: string) {
  const d = e?.response?.data

  if (d?.errors) return Object.values(d.errors).flat().join(' ')

  return d?.message || fallback
}

function fill(data: any) {
  record.value = data

  for (const item of data.items) {
    approvedQty[item.id] = item.approved_qty ?? item.requested_qty
  }
}

async function load() {
  loading.value = true
  error.value = null
  try {
    fill((await api.indent(id)).data.body)
  } catch (e: any) {
    error.value = message(e, 'Could not load the indent.')
  } finally {
    loading.value = false
  }
}

async function run(action: () => Promise<any>, done: string) {
  busy.value = true
  error.value = null
  success.value = null
  try {
    fill((await action()).data.body)
    success.value = done
  } catch (e: any) {
    error.value = message(e, 'The action failed.')
  } finally {
    busy.value = false
  }
}

const submit = () => run(() => api.submitIndent(id), 'Submitted for approval.')
const withdraw = () => run(() => api.withdrawIndent(id), 'Indent withdrawn.')

function decide(decision: 'approve' | 'reject' | 'return') {
  const payload: Record<string, unknown> = { decision, remarks: remarks.value || null }

  if (decision === 'approve') {
    payload.lines = record.value.items.map((item: any) => ({ id: item.id, approved_qty: String(approvedQty[item.id] ?? '0') }))
  }

  return run(() => api.decideIndent(id, payload), decision === 'approve' ? 'Approved at this level.' : `Indent ${decision === 'reject' ? 'rejected' : 'returned'}.`)
}

onMounted(load)
</script>

<template>
  <div v-if="record">
    <VCard class="mb-4">
      <VCardTitle class="d-flex align-center">
        {{ record.number }}
        <VChip class="ms-3" size="small" variant="tonal">{{ record.status.replace('_', ' ') }}</VChip>
        <VSpacer />
        <VBtn variant="text" :to="{ name: 'admin.indents.index' }">Back to list</VBtn>
      </VCardTitle>
      <VCardText>
        <VRow dense>
          <VCol cols="12" md="3"><strong>Department:</strong> {{ record.department?.name }}</VCol>
          <VCol cols="12" md="3"><strong>Cost centre:</strong> {{ record.cost_centre?.name ?? '—' }}</VCol>
          <VCol cols="12" md="3"><strong>Requested by:</strong> {{ record.requested_by?.name }}</VCol>
          <VCol cols="12" md="3"><strong>Priority:</strong> {{ record.priority }}</VCol>
          <VCol cols="12" md="3"><strong>Date:</strong> {{ formatIndentDate(record.indent_date) }}</VCol>
          <VCol cols="12" md="3"><strong>Ready by date and time:</strong> {{ formatIndentDateTime(record.required_at) }}</VCol>
          <VCol cols="12" md="6"><strong>Purpose:</strong> {{ record.purpose }}</VCol>
          <VCol v-if="record.remarks" cols="12"><strong>Remarks:</strong> {{ record.remarks }}</VCol>
        </VRow>
      </VCardText>
      <VCardActions v-if="record.can.edit || record.can.submit || record.can.withdraw">
        <VSpacer />
        <VBtn v-if="record.can.edit" variant="tonal" :to="{ name: 'admin.indents.edit', params: { id } }">Edit</VBtn>
        <VBtn v-if="record.can.submit" color="primary" :loading="busy" @click="submit">Submit for approval</VBtn>
        <VBtn v-if="record.can.withdraw" variant="text" color="error" :loading="busy" @click="withdraw">Withdraw</VBtn>
      </VCardActions>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VAlert v-if="success" class="mb-4" closable type="success" variant="tonal" @click:close="success = null">{{ success }}</VAlert>

    <VCard class="mb-4">
      <VCardTitle>Items</VCardTitle>
      <VTable>
        <thead>
          <tr>
            <th>Item</th>
            <th>Unit</th>
            <th class="text-end">Requested</th>
            <th class="text-end">Approved</th>
            <th class="text-end">Rate</th>
            <th class="text-end">Approved value</th>
            <th>Status</th>
            <th>Remarks</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in record.items" :key="item.id">
            <td>{{ item.ingredient?.name }}</td>
            <td>{{ item.unit?.symbol ?? item.unit?.name ?? '' }}</td>
            <td class="text-end">{{ item.requested_qty }}</td>
            <td class="text-end">
              <VTextField
                v-if="record.can.approve"
                v-model="approvedQty[item.id]"
                density="compact"
                hide-details
                inputmode="decimal"
                style="max-inline-size: 120px; margin-inline-start: auto"
              />
              <span v-else>{{ item.approved_qty ?? '—' }}</span>
            </td>
            <td class="text-end">{{ item.cost_per_unit?.toFixed(2) ?? '0.00' }}</td>
            <td class="text-end">{{ item.approved_value?.toFixed(2) ?? '0.00' }}</td>
            <td>{{ item.status.replace('_', ' ') }}</td>
            <td>{{ item.remarks ?? '' }}</td>
          </tr>
        </tbody>
      </VTable>
      <VCardText v-if="record.value" class="d-flex flex-wrap gap-6 justify-end">
        <div>Requested value: <strong>{{ record.value.requested?.toFixed(2) }}</strong></div>
        <div>Approved value: <strong>{{ record.value.approved?.toFixed(2) }}</strong></div>
        <div>Issued value: <strong>{{ record.value.issued?.toFixed(2) }}</strong></div>
      </VCardText>
    </VCard>

    <VCard v-if="record.can.approve" class="mb-4">
      <VCardTitle>Decision — {{ decisionLabel }}</VCardTitle>
      <VCardText>
        <VTextarea v-model="remarks" label="Remarks (required to reject or return)" rows="2" />
      </VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn variant="text" color="warning" :loading="busy" :disabled="!remarks" @click="decide('return')">Return</VBtn>
        <VBtn variant="text" color="error" :loading="busy" :disabled="!remarks" @click="decide('reject')">Reject</VBtn>
        <VBtn color="primary" :loading="busy" @click="decide('approve')">Approve</VBtn>
      </VCardActions>
    </VCard>

    <VCard v-if="record.approvals?.length" class="mb-4">
      <VCardTitle>Approval history</VCardTitle>
      <VList lines="two">
        <VListItem v-for="entry in record.approvals" :key="entry.id">
          <VListItemTitle>{{ entry.level_name }} — {{ entry.action }}</VListItemTitle>
          <VListItemSubtitle>{{ entry.actor?.name }} · {{ entry.created_at }}{{ entry.remarks ? ' · ' + entry.remarks : '' }}</VListItemSubtitle>
        </VListItem>
      </VList>
    </VCard>
  </div>
  <VProgressLinear v-else-if="loading" indeterminate />
  <VAlert v-else-if="error" type="error" variant="tonal">{{ error }}</VAlert>
</template>
