<script lang="ts" setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { type PublicOrderStatus, publicOrderStatus } from '@/modules/order/api/publicOrderStatus.api.ts'

const REFRESH_MS = 5000

const route = useRoute()
const token = String(route.params.token ?? '')

const order = ref<PublicOrderStatus | null>(null)
const notFound = ref(false)
const expired = ref(false)
const connectionLost = ref(false)
const updatedAt = ref<Date | null>(null)
let timer: ReturnType<typeof setInterval> | undefined

// Takeaway journey. "served" is a dine-in state, shown as picked up.
const steps = [
  { key: 'pending', label: 'Order received', detail: 'We have your order.', icon: 'tabler-receipt' },
  { key: 'confirmed', label: 'Confirmed', detail: 'The kitchen has accepted it.', icon: 'tabler-circle-check' },
  { key: 'preparing', label: 'Being prepared', detail: 'Your food is being made.', icon: 'tabler-chef-hat' },
  { key: 'ready', label: 'Ready for pickup', detail: 'Please collect it at the counter.', icon: 'tabler-shopping-bag' },
  { key: 'completed', label: 'Picked up', detail: 'Enjoy your meal!', icon: 'tabler-mood-smile' },
]

const finished = ['completed', 'served', 'cancelled', 'refunded', 'merged']

// Item-level labels. "served" items are picked up; cancelled/refunded items are not part of the order any more.
const itemStates: Record<string, { label: string, icon: string, color: string }> = {
  pending: { label: 'Waiting', icon: 'tabler-clock', color: 'warning' },
  preparing: { label: 'Preparing', icon: 'tabler-chef-hat', color: 'info' },
  ready: { label: 'Ready', icon: 'tabler-shopping-bag', color: 'success' },
  served: { label: 'Picked up', icon: 'tabler-check', color: 'success' },
  cancelled: { label: 'Cancelled', icon: 'tabler-circle-x', color: 'error' },
  refunded: { label: 'Refunded', icon: 'tabler-circle-x', color: 'error' },
}

const itemMeta = (state: string) => itemStates[state] ?? { label: state, icon: 'tabler-point', color: 'default' }

const activeItems = computed(() =>
  (order.value?.items ?? []).filter((item) => item.status !== 'cancelled' && item.status !== 'refunded'),
)
const readyItemCount = computed(() =>
  activeItems.value.filter((item) => item.status === 'ready' || item.status === 'served').length,
)

const status = computed(() => order.value?.status ?? '')
const isCancelled = computed(() => status.value === 'cancelled' || status.value === 'refunded')
const currentIndex = computed(() => {
  if (status.value === 'served') return steps.length - 1

  return steps.findIndex((step) => step.key === status.value)
})

const paymentLabel = computed(() => {
  const value = order.value?.payment_status
  if (value === 'paid') return 'Paid'
  if (value === 'partially_paid') return 'Partly paid'

  return 'Payment due'
})

const updatedLabel = computed(() =>
  updatedAt.value ? updatedAt.value.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' }) : '',
)

async function load(): Promise<void> {
  try {
    order.value = (await publicOrderStatus(token)).data.body
    updatedAt.value = new Date()
    connectionLost.value = false

    if (finished.includes(order.value.status)) stop()
  } catch (error: any) {
    if (error?.response?.status === 404) {
      notFound.value = true
      stop()

      return
    }

    // The link closes a few minutes after the order is picked up.
    if (error?.response?.status === 410) {
      expired.value = true
      order.value = null
      stop()

      return
    }

    // Keep trying on the next tick; the customer may just have a weak connection.
    connectionLost.value = true
  }
}

function stop(): void {
  if (timer !== undefined) clearInterval(timer)
  timer = undefined
}

onMounted(() => {
  load()
  timer = setInterval(load, REFRESH_MS)
})

onBeforeUnmount(stop)
</script>

<template>
  <div class="order-status-page">
    <VContainer class="py-8" style="max-width: 560px">
      <VCard v-if="expired" rounded="lg" class="pa-6 text-center">
        <VIcon icon="tabler-clock-x" size="40" color="warning" />
        <h1 class="text-h6 mt-3">This link has expired</h1>
        <p class="text-body-2 text-medium-emphasis mt-2">
          Your order was collected, so this status page is closed. Thank you for ordering with us!
        </p>
      </VCard>

      <VCard v-else-if="notFound" rounded="lg" class="pa-6 text-center">
        <VIcon icon="tabler-alert-circle" size="40" color="warning" />
        <h1 class="text-h6 mt-3">Order not found</h1>
        <p class="text-body-2 text-medium-emphasis mt-2">
          This link is not valid. Check the link from your WhatsApp message, or ask the counter for help.
        </p>
      </VCard>

      <template v-else-if="order">
        <VCard rounded="lg" class="pa-5 mb-4">
          <div class="d-flex align-center justify-space-between flex-wrap ga-2">
            <div>
              <div class="text-caption text-medium-emphasis">Takeaway order</div>
              <div class="text-h6 font-weight-bold">{{ order.reference_no }}</div>
            </div>
            <VChip :color="isCancelled ? 'error' : 'success'" variant="tonal" size="small">
              {{ paymentLabel }}
            </VChip>
          </div>
          <div v-if="order.branch_name" class="text-body-2 text-medium-emphasis mt-1">{{ order.branch_name }}</div>
        </VCard>

        <VCard rounded="lg" class="pa-5">
          <div v-if="isCancelled" class="d-flex align-center ga-3">
            <VIcon icon="tabler-circle-x" color="error" size="32" />
            <div>
              <div class="text-subtitle-1 font-weight-bold">{{ order.status === 'refunded' ? 'Refunded' : 'Cancelled' }}</div>
              <div class="text-body-2 text-medium-emphasis">Please contact the counter if you have questions.</div>
            </div>
          </div>

          <ul v-else class="status-steps">
            <li
              v-for="(step, index) in steps"
              :key="step.key"
              :class="{ done: index < currentIndex, current: index === currentIndex }"
            >
              <span class="step-icon">
                <VIcon :icon="index <= currentIndex ? 'tabler-check' : step.icon" size="18" />
              </span>
              <div>
                <div class="step-label">{{ step.label }}</div>
                <div v-if="index === currentIndex" class="step-detail">{{ step.detail }}</div>
              </div>
            </li>
          </ul>
        </VCard>

        <VCard v-if="order.items?.length" rounded="lg" class="pa-5 mt-4">
          <div class="d-flex align-center justify-space-between mb-2">
            <div class="text-subtitle-1 font-weight-bold">Your items</div>
            <div class="text-caption text-medium-emphasis">{{ readyItemCount }} of {{ activeItems.length }} ready</div>
          </div>
          <ul class="item-list">
            <li v-for="(item, index) in order.items" :key="index">
              <span class="item-name">{{ item.quantity }} × {{ item.name }}</span>
              <VChip size="small" variant="tonal" :color="itemMeta(item.status).color" :prepend-icon="itemMeta(item.status).icon">
                {{ itemMeta(item.status).label }}
              </VChip>
            </li>
          </ul>
        </VCard>

        <p class="text-caption text-medium-emphasis text-center mt-4">
          <span v-if="connectionLost">Connection lost. Retrying…</span>
          <span v-else>Live. Updated {{ updatedLabel }}</span>
        </p>
      </template>

      <VCard v-else rounded="lg" class="pa-6 text-center">
        <VProgressCircular indeterminate color="primary" />
        <p class="text-body-2 mt-3">Loading your order…</p>
      </VCard>
    </VContainer>
  </div>
</template>

<style scoped>
.status-steps {
  list-style: none;
  padding: 0;
  margin: 0;
}

.status-steps li {
  display: flex;
  align-items: flex-start;
  gap: 14px;
  padding: 12px 0;
  opacity: 0.5;
}

.status-steps li.done,
.status-steps li.current {
  opacity: 1;
}

.status-steps li + li {
  border-top: 1px dashed rgba(var(--v-border-color), var(--v-border-opacity));
}

.step-icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: rgba(var(--v-theme-on-surface), 0.08);
  flex-shrink: 0;
}

.status-steps li.done .step-icon,
.status-steps li.current .step-icon {
  background: rgb(var(--v-theme-success));
  color: #fff;
}

.item-list {
  list-style: none;
  padding: 0;
  margin: 0;
}

.item-list li {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 10px 0;
}

.item-list li + li {
  border-top: 1px dashed rgba(var(--v-border-color), var(--v-border-opacity));
}

.item-name {
  font-weight: 500;
}

.step-label {
  font-weight: 600;
}

.step-detail {
  font-size: 0.875rem;
  color: rgba(var(--v-theme-on-surface), 0.7);
}
</style>
