<script lang="ts" setup>
import { computed, onMounted, ref } from 'vue'
import { useToast } from 'vue-toastification'
import {
  createDriverPayout, getFinancialAnalytics, getFinancialSummary, getFirstBranchId, getRiderLedger, listPayoutIssues,
  raisePayoutIssue, recordCodHandover, resolvePayoutIssue, voidDriverEarning,
} from '@/modules/delivery/api/delivery.api.ts'

const toast = useToast()
const branchId = ref(0)
const today = () => new Date().toISOString().slice(0, 10)
const monthStart = () => { const d = new Date(); return new Date(d.getFullYear(), d.getMonth(), 1).toISOString().slice(0, 10) }
const from = ref(monthStart())
const to = ref(today())
const money = (n: unknown) => `Rs ${Number(n || 0).toFixed(2)}`

const summary = ref<any[]>([])
const analytics = ref<{ days: any[]; totals: any } | null>(null)
const openIssues = ref<any[]>([])

const ledger = ref<any>(null)
const ledgerOpen = ref(false)
const handover = ref<{ amount: number; notes: string }>({ amount: 0, notes: '' })
const payout = ref({ from: monthStart(), to: today(), reference: '', notes: '' })
const issue = ref({ message: '', earning_id: null as number | null })
const resolution = ref<Record<number, string>>({})

const totalOwed = computed(() => summary.value.reduce((s, r) => s + Number(r.cod_owed || 0), 0))

async function loadAll() {
  if (!branchId.value) return
  try {
    summary.value = await getFinancialSummary(branchId.value, from.value, to.value)
    analytics.value = await getFinancialAnalytics(branchId.value, from.value, to.value)
    openIssues.value = await listPayoutIssues(branchId.value, 'open')
  } catch (e: any) {
    toast.error(e?.response?.data?.message || 'Could not load financials.')
  }
}

async function openLedger(r: any) {
  ledger.value = await getRiderLedger(r.rider_id)
  handover.value = { amount: 0, notes: '' }
  payout.value = { from: monthStart(), to: today(), reference: '', notes: '' }
  issue.value = { message: '', earning_id: null }
  ledgerOpen.value = true
}

async function refreshLedger() {
  if (ledger.value) ledger.value = await getRiderLedger(ledger.value.rider_id)
  await loadAll()
}

async function doHandover() {
  try {
    await recordCodHandover(ledger.value.rider_id, Number(handover.value.amount), handover.value.notes || undefined)
    toast.success('Cash handover recorded.')
    await refreshLedger()
  } catch (e: any) {
    toast.error(e?.response?.data?.message || 'Could not record the handover.')
  }
}

async function doVoid(e: any) {
  const reason = window.prompt('Reason for voiding this earning:')
  if (!reason) return
  try {
    await voidDriverEarning(e.id, reason)
    toast.success('Earning voided.')
    await refreshLedger()
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not void.')
  }
}

async function doPayout() {
  try {
    await createDriverPayout({ rider_id: ledger.value.rider_id, from: payout.value.from, to: payout.value.to, reference: payout.value.reference || undefined, notes: payout.value.notes || undefined })
    toast.success('Payout recorded. Those earnings are now paid.')
    await refreshLedger()
  } catch (e: any) {
    toast.error(e?.response?.data?.message || 'Could not record the payout.')
  }
}

async function doRaise() {
  try {
    await raisePayoutIssue(ledger.value.rider_id, issue.value.message, issue.value.earning_id)
    toast.success('Issue logged.')
    issue.value = { message: '', earning_id: null }
    await refreshLedger()
  } catch (e: any) {
    toast.error(e?.response?.data?.message || 'Could not log the issue.')
  }
}

async function doResolve(i: any) {
  const text = (resolution.value[i.id] || '').trim()
  if (!text) return toast.error('Write how it was resolved.')
  try {
    await resolvePayoutIssue(i.id, text)
    toast.success('Issue resolved.')
    await refreshLedger()
  } catch (e: any) {
    toast.error(e?.response?.data?.message || 'Could not resolve.')
  }
}

onMounted(async () => {
  branchId.value = await getFirstBranchId()
  await loadAll()
})
</script>

<template>
  <div>
    <div class="d-flex align-center justify-space-between mb-4 flex-wrap gap-2">
      <h4 class="text-h4">Driver financials</h4>
      <div class="d-flex gap-2 align-center">
        <VTextField v-model="from" type="date" label="From" density="compact" hide-details style="max-width: 175px" />
        <VTextField v-model="to" type="date" label="To" density="compact" hide-details style="max-width: 175px" />
        <VBtn variant="tonal" @click="loadAll">Apply</VBtn>
      </div>
    </div>

    <VCard class="mb-6">
      <VCardTitle class="d-flex justify-space-between">
        <span>Drivers</span>
        <span class="text-body-2">Cash owed by drivers now: {{ money(totalOwed) }}</span>
      </VCardTitle>
      <VDataTable
        :headers="[{ title: 'Driver', key: 'name' }, { title: 'Delivered', key: 'delivered' }, { title: 'Earnings (period)', key: 'earnings' }, { title: 'COD owed now', key: 'cod_owed' }, { title: '', key: 'actions', sortable: false, align: 'end' }]"
        :items="summary" item-value="rider_id" density="comfortable"
      >
        <template #item.earnings="{ item }">{{ money(item.earnings) }}</template>
        <template #item.cod_owed="{ item }"><span :class="item.cod_owed > 0 ? 'text-warning' : ''">{{ money(item.cod_owed) }}</span></template>
        <template #item.actions="{ item }"><VBtn size="small" variant="text" @click="openLedger(item)">Open</VBtn></template>
        <template #no-data><div class="pa-4 text-medium-emphasis">No approved drivers yet.</div></template>
      </VDataTable>
    </VCard>

    <VCard class="mb-6">
      <VCardTitle>Open payout issues</VCardTitle>
      <VCardText v-if="!openIssues.length" class="text-medium-emphasis">No open issues.</VCardText>
      <VCardText v-for="i in openIssues" :key="i.id" class="border-b">
        <div><strong>{{ i.rider?.name }}</strong> · {{ i.message }}</div>
        <div class="text-caption text-medium-emphasis mb-2">Logged {{ i.created_at }} by {{ i.raised_by || 'staff' }}</div>
        <div class="d-flex gap-2">
          <VTextField v-model="resolution[i.id]" label="How it was resolved" density="compact" hide-details />
          <VBtn size="small" color="primary" @click="doResolve(i)">Resolve</VBtn>
        </div>
      </VCardText>
    </VCard>

    <VCard>
      <VCardTitle>Analytics {{ from }} to {{ to }}</VCardTitle>
      <VCardText v-if="analytics" class="d-flex flex-wrap gap-6 mb-2">
        <div><div class="text-caption">Delivered</div><strong>{{ analytics.totals.delivered }}</strong></div>
        <div><div class="text-caption">Delivery fees</div><strong>{{ money(analytics.totals.delivery_fees) }}</strong></div>
        <div><div class="text-caption">COD collected</div><strong>{{ money(analytics.totals.cod_collected) }}</strong></div>
        <div><div class="text-caption">Driver earnings</div><strong>{{ money(analytics.totals.earnings) }}</strong></div>
      </VCardText>
      <VDataTable
        v-if="analytics"
        :headers="[{ title: 'Day', key: 'date' }, { title: 'Delivered', key: 'delivered' }, { title: 'Delivery fees', key: 'delivery_fees' }, { title: 'COD collected', key: 'cod_collected' }, { title: 'Driver earnings', key: 'earnings' }]"
        :items="analytics.days" item-value="date" density="compact"
      >
        <template #item.delivery_fees="{ item }">{{ money(item.delivery_fees) }}</template>
        <template #item.cod_collected="{ item }">{{ money(item.cod_collected) }}</template>
        <template #item.earnings="{ item }">{{ money(item.earnings) }}</template>
        <template #no-data><div class="pa-4 text-medium-emphasis">No completed deliveries in this range.</div></template>
      </VDataTable>
    </VCard>

    <VDialog :model-value="ledgerOpen" max-width="860" @update:model-value="v => (ledgerOpen = v)">
      <VCard v-if="ledger">
        <VCardTitle>{{ ledger.name }}</VCardTitle>
        <VCardText>
          <div class="d-flex flex-wrap gap-6 mb-4">
            <div><div class="text-caption">Cash owed to branch</div><strong :class="ledger.cod_owed > 0 ? 'text-warning' : ''">{{ money(ledger.cod_owed) }}</strong></div>
            <div><div class="text-caption">Unpaid earnings</div><strong>{{ money(ledger.unpaid) }}</strong></div>
          </div>

          <VRow>
            <VCol cols="12" md="6">
              <div class="text-subtitle-2 mb-2">Record cash handover</div>
              <VTextField v-model.number="handover.amount" type="number" min="0" label="Amount (Rs)" density="compact" />
              <VTextField v-model="handover.notes" label="Notes" density="compact" />
              <VBtn size="small" color="primary" :disabled="!(ledger.cod_owed > 0)" @click="doHandover">Record handover</VBtn>
            </VCol>
            <VCol cols="12" md="6">
              <div class="text-subtitle-2 mb-2">Pay out earnings</div>
              <VTextField v-model="payout.from" type="date" label="Earned from" density="compact" />
              <VTextField v-model="payout.to" type="date" label="Earned to" density="compact" />
              <VTextField v-model="payout.reference" label="Payment reference (UPI/cash)" density="compact" />
              <VBtn size="small" color="primary" :disabled="!(ledger.unpaid > 0)" @click="doPayout">Mark as paid</VBtn>
            </VCol>
          </VRow>

          <div class="text-subtitle-2 mt-6 mb-2">Earnings</div>
          <VDataTable
            :headers="[{ title: 'Delivery', key: 'delivery_id' }, { title: 'Amount', key: 'amount' }, { title: 'Status', key: 'status' }, { title: 'Paid', key: 'payout_batch_id' }, { title: '', key: 'actions', sortable: false }]"
            :items="ledger.earnings" item-value="id" density="compact"
          >
            <template #item.amount="{ item }">{{ money(item.amount) }}</template>
            <template #item.payout_batch_id="{ item }">{{ item.payout_batch_id ? `batch #${item.payout_batch_id}` : '—' }}</template>
            <template #item.actions="{ item }"><VBtn v-if="item.status === 'pending' && !item.payout_batch_id" size="small" variant="text" color="error" @click="doVoid(item)">Void</VBtn></template>
          </VDataTable>

          <div class="text-subtitle-2 mt-6 mb-2">Cash handovers</div>
          <div v-if="!ledger.handovers.length" class="text-body-2 text-medium-emphasis">None yet.</div>
          <div v-for="h in ledger.handovers" :key="h.id" class="text-body-2">{{ h.created_at }} · {{ money(h.amount) }} · {{ h.recorded_by || '' }} {{ h.notes ? '· ' + h.notes : '' }}</div>

          <div class="text-subtitle-2 mt-6 mb-2">Payout issues</div>
          <div v-for="i in ledger.issues" :key="i.id" class="text-body-2 mb-1">
            <span :class="i.status === 'open' ? 'text-warning' : 'text-medium-emphasis'">{{ i.status }}</span> · {{ i.message }}<span v-if="i.resolution"> → {{ i.resolution }}</span>
          </div>
          <div class="d-flex gap-2 mt-2">
            <VTextField v-model="issue.message" label="Log a payout issue" density="compact" hide-details />
            <VBtn size="small" variant="tonal" :disabled="!issue.message" @click="doRaise">Log</VBtn>
          </div>

          <div class="text-subtitle-2 mt-6 mb-2">Payout history</div>
          <div v-if="!ledger.payouts.length" class="text-body-2 text-medium-emphasis">None yet.</div>
          <div v-for="p in ledger.payouts" :key="p.id" class="text-body-2">#{{ p.id }} · {{ p.period_from }} to {{ p.period_to }} · {{ money(p.total) }} · {{ p.reference || 'no reference' }}</div>
        </VCardText>
        <VCardActions><VSpacer /><VBtn variant="text" @click="ledgerOpen = false">Close</VBtn></VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
