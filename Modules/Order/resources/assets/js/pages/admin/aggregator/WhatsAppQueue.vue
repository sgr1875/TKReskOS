<script lang="ts" setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import {
  acceptWhatsAppOrder,
  cancelWhatsAppOrder,
  confirmWhatsAppPayment,
  getWhatsAppPaymentSettings,
  listWhatsAppOrders,
  saveWhatsAppPaymentSettings,
  type WhatsAppOrderRow,
} from '@/modules/order/api/whatsappOrder.api.ts'

const POLL_MS = 15000
const SOUND_KEY = 'wa-orders-sound'

const rows = ref<WhatsAppOrderRow[]>([])
const loading = ref(false)
const error = ref<string | null>(null)
const info = ref<string | null>(null)
const busyId = ref<number | null>(null)
const releaseOnPayment = ref(false)
const savingSwitch = ref(false)

// Sound: a new order plays a three-tone alert. Browsers block audio until the user clicks once, so the
// first click on "Enable order sound" creates the audio context.
const soundOn = ref(localStorage.getItem(SOUND_KEY) === '1')
const audioReady = ref(false)
let audio: AudioContext | null = null
const knownIds = new Set<number>()
let firstLoad = true
let timer: number | undefined

const headers = [
  { title: 'Reference', key: 'reference_no' },
  { title: 'Time', key: 'created_at' },
  { title: 'Items', key: 'items', align: 'end' as const },
  { title: 'Total', key: 'total', align: 'end' as const },
  { title: 'Customer', key: 'phone' },
  { title: 'Status', key: 'status' },
  { title: 'Payment', key: 'payment_status' },
  { title: '', key: 'actions', sortable: false, align: 'end' as const },
]

const money = (v: number) => `₹${Number(v ?? 0).toFixed(2)}`
const timeOf = (v: string) => (v ? v.slice(11, 16) : '')
const statusColor = (s: string) => (s === 'pending' ? 'warning' : s === 'confirmed' ? 'info' : 'success')
const paymentLabel = (s: string | null) =>
  s === 'paid' ? 'Paid' : s === 'reference_received' ? 'Reference sent' : s === 'awaiting' ? 'Awaiting payment' : '—'
const paymentColor = (s: string | null) => (s === 'paid' ? 'success' : s === 'reference_received' ? 'warning' : 'default')
// Accept sends the order to the kitchen. Pending and confirmed orders are both still held.
const canAccept = (s: string) => s === 'pending' || s === 'confirmed'
// A cancelled order can never be paid, so the payment button is hidden for it.
const canConfirmPayment = (row: WhatsAppOrderRow) => row.status !== 'cancelled' && !!row.payment_status && row.payment_status !== 'paid'
// Cancel is offered only for unpaid, open orders. Paid orders need a refund from the payments screen.
const canCancel = (row: WhatsAppOrderRow) =>
  row.payment_status !== 'paid' && ['pending', 'confirmed', 'preparing', 'ready'].includes(row.status)
// Inline confirmation instead of a dialog: the row shows "Cancel this order?" until the staff answers.
const cancelAskId = ref<number | null>(null)

async function cancelOrder(row: WhatsAppOrderRow) {
  busyId.value = row.id
  error.value = null
  info.value = null
  try {
    const { data } = await cancelWhatsAppOrder(row.id)
    info.value = data.message || `Order ${row.reference_no} cancelled.`
    cancelAskId.value = null
    await load(true)
  } catch (e: any) {
    error.value = e?.response?.data?.message || `Could not cancel order ${row.reference_no}.`
  } finally {
    busyId.value = null
  }
}

function unlockAudio() {
  if (!audio) {
    audio = new (window.AudioContext || (window as any).webkitAudioContext)()
  }
  audio.resume()
  audioReady.value = true
}

function toggleSound() {
  soundOn.value = !soundOn.value
  localStorage.setItem(SOUND_KEY, soundOn.value ? '1' : '0')
  if (soundOn.value) {
    unlockAudio()
    playAlert()
  }
}

function playAlert() {
  if (!audio || !soundOn.value) return
  const ctx = audio
  const start = ctx.currentTime
  ;[0, 0.35, 0.7].forEach((offset, i) => {
    const osc = ctx.createOscillator()
    const gain = ctx.createGain()
    osc.type = 'sine'
    osc.frequency.value = i === 1 ? 1047 : 784
    gain.gain.setValueAtTime(0.0001, start + offset)
    gain.gain.exponentialRampToValueAtTime(0.3, start + offset + 0.02)
    gain.gain.exponentialRampToValueAtTime(0.0001, start + offset + 0.25)
    osc.connect(gain).connect(ctx.destination)
    osc.start(start + offset)
    osc.stop(start + offset + 0.3)
  })
}

async function load(silent = false) {
  if (!silent) loading.value = true
  if (!silent) error.value = null
  try {
    const list: WhatsAppOrderRow[] = (await listWhatsAppOrders()).data.body ?? []
    const fresh = list.filter(r => !knownIds.has(r.id))
    list.forEach(r => knownIds.add(r.id))
    rows.value = list
    if (!firstLoad && fresh.length > 0) {
      playAlert()
      info.value = `${fresh.length} new WhatsApp order${fresh.length > 1 ? 's' : ''}: ${fresh.map(r => r.reference_no).join(', ')}`
    }
    firstLoad = false
  } catch (e: any) {
    if (!silent) error.value = e?.response?.data?.message || 'Could not load WhatsApp orders.'
  } finally {
    loading.value = false
  }
}

async function loadSettings() {
  try {
    releaseOnPayment.value = Boolean((await getWhatsAppPaymentSettings()).data.body?.release_on_payment)
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not load the payment setting.'
  }
}

async function toggleRelease(value: boolean | null) {
  savingSwitch.value = true
  error.value = null
  try {
    await saveWhatsAppPaymentSettings(!!value)
    releaseOnPayment.value = !!value
    info.value = value
      ? 'Orders will go to the kitchen as soon as their payment is confirmed.'
      : 'Orders wait for you to accept them, even after payment is confirmed.'
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not save the setting.'
  } finally {
    savingSwitch.value = false
  }
}

async function confirmPayment(row: WhatsAppOrderRow) {
  busyId.value = row.id
  error.value = null
  info.value = null
  try {
    const { data } = await confirmWhatsAppPayment(row.id)
    info.value = data.message || `Payment confirmed for ${row.reference_no}.`
    await load(true)
  } catch (e: any) {
    error.value = e?.response?.data?.message || `Could not confirm payment for ${row.reference_no}.`
  } finally {
    busyId.value = null
  }
}

async function accept(row: WhatsAppOrderRow) {
  busyId.value = row.id
  error.value = null
  info.value = null
  try {
    await acceptWhatsAppOrder(row.id)
    info.value = `Order ${row.reference_no} sent to the kitchen.`
    await load(true)
  } catch (e: any) {
    error.value = e?.response?.data?.message || `Could not accept order ${row.reference_no}.`
  } finally {
    busyId.value = null
  }
}

onMounted(() => {
  load()
  loadSettings()
  if (soundOn.value) unlockAudio()
  timer = window.setInterval(() => load(true), POLL_MS)
})

onBeforeUnmount(() => {
  if (timer) window.clearInterval(timer)
})
</script>

<template>
  <div class="wa-queue">
    <div class="wa-head">
      <div>
        <h1 class="wa-title">WhatsApp orders</h1>
        <p class="wa-hint">
          Orders placed by customers on WhatsApp today. The customer sends the UPI reference after paying; confirm the
          payment after you see it in your bank or UPI app, then accept the order to send it to the kitchen.
        </p>
      </div>
      <div class="wa-head-actions">
        <RouterLink class="wa-link" :to="{ name: 'admin.aggregators.whatsapp-messages' }">Bot messages</RouterLink>
        <VBtn variant="tonal" color="success" prepend-icon="tabler-refresh" :loading="loading" @click="load()">Refresh</VBtn>
      </div>
    </div>

    <div class="wa-controls">
      <VSwitch
        :model-value="releaseOnPayment"
        :loading="savingSwitch"
        color="success"
        density="compact"
        hide-details
        label="Send to kitchen automatically when payment is confirmed"
        @update:model-value="toggleRelease"
      />
      <div class="wa-sound">
        <VBtn v-if="!soundOn" variant="tonal" color="success" size="small" prepend-icon="tabler-bell" @click="toggleSound">
          Enable order sound
        </VBtn>
        <VBtn v-else variant="text" size="small" prepend-icon="tabler-bell-off" @click="toggleSound">Sound on (turn off)</VBtn>
        <span v-if="soundOn && !audioReady" class="wa-muted">Click the page once to allow sound.</span>
      </div>
    </div>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VAlert v-if="info" class="mb-4" closable type="success" variant="tonal" @click:close="info = null">{{ info }}</VAlert>

    <VCard elevation="0" class="wa-card">
      <VDataTable :headers="headers" :items="rows" :loading="loading" :items-per-page="-1" density="compact" hover>
        <template #item.created_at="{ item }">{{ timeOf(item.created_at) }}</template>
        <template #item.total="{ item }">{{ money(item.total) }}</template>
        <template #item.status="{ item }">
          <VChip size="small" variant="tonal" :color="statusColor(item.status)">{{ item.status }}</VChip>
        </template>
        <template #item.payment_status="{ item }">
          <div class="wa-pay">
            <VChip size="small" variant="tonal" :color="paymentColor(item.payment_status)">{{ paymentLabel(item.payment_status) }}</VChip>
            <span v-if="item.payment_reference" class="wa-utr">UTR {{ item.payment_reference }}</span>
          </div>
        </template>
        <template #item.actions="{ item }">
          <div class="wa-row-actions">
            <template v-if="cancelAskId === item.id">
              <span class="wa-ask">Cancel this order?</span>
              <VBtn size="small" color="error" variant="flat" :loading="busyId === item.id" @click="cancelOrder(item)">Yes, cancel</VBtn>
              <VBtn size="small" variant="text" :disabled="busyId === item.id" @click="cancelAskId = null">Keep order</VBtn>
            </template>
            <template v-else>
              <VBtn
                v-if="canConfirmPayment(item)"
                size="small"
                color="success"
                variant="outlined"
                :loading="busyId === item.id"
                prepend-icon="tabler-cash"
                @click="confirmPayment(item)"
              >Confirm payment</VBtn>
              <VBtn
                v-if="canAccept(item.status)"
                size="small"
                color="success"
                variant="flat"
                :loading="busyId === item.id"
                prepend-icon="tabler-check"
                @click="accept(item)"
              >Accept</VBtn>
              <VBtn
                v-if="canCancel(item)"
                size="small"
                color="error"
                variant="outlined"
                prepend-icon="tabler-x"
                @click="cancelAskId = item.id"
              >Cancel</VBtn>
            </template>
          </div>
        </template>
        <template #no-data>
          <div class="wa-empty">No WhatsApp orders today yet.</div>
        </template>
      </VDataTable>
    </VCard>
  </div>
</template>

<style scoped>
.wa-queue { --green: #0E7A3E; --saffron: #E8590C; --ink: #1B2A20; --muted: #5B6B60; color: var(--ink); }
.wa-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
.wa-title { margin: 0; font-size: 22px; font-weight: 700; color: #075429 !important; }
.wa-head-actions { display: flex; align-items: center; gap: 12px; }
.wa-link { color: #0E7A3E; font-weight: 600; font-size: 13px; text-decoration: underline; }
.wa-hint { margin: 4px 0 0; font-size: 13px; color: var(--muted); max-width: 720px; }
.wa-controls { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 12px; }
.wa-sound { display: flex; align-items: center; gap: 10px; }
.wa-muted { font-size: 12px; color: var(--muted); }
.wa-card { border: 1px solid #DCE9E0; border-top: 3px solid var(--saffron); border-radius: 14px; }
.wa-empty { padding: 20px; color: var(--muted); font-size: 13px; }
.wa-pay { display: flex; flex-direction: column; align-items: flex-start; gap: 2px; }
.wa-utr { font-size: 11px; color: var(--muted); font-family: monospace; }
.wa-row-actions { display: flex; justify-content: flex-end; gap: 6px; flex-wrap: wrap; align-items: center; }
.wa-ask { font-size: 13px; color: #5B6B60; margin-right: 4px; }
</style>
