<script lang="ts" setup>
import { computed, ref, watch } from 'vue'
import { http } from '@/modules/core/api/http.ts'

export interface AggregatorPlatformRow {
  platform: 'swiggy' | 'zomato'
  label: string
  orders: number
  books: string
  received: string | null
  reference: string | null
  difference: string | null
}

const props = defineProps<{
  branchId: number
  date: string
  platforms: AggregatorPlatformRow[]
  closed: boolean
}>()
const emit = defineEmits<{ saved: [] }>()

const inputs = ref<Record<string, { amount: string; reference: string }>>({})
const saving = ref<string | null>(null)
const error = ref<string | null>(null)
const notice = ref<string | null>(null)

// Keep the typed values in sync with the saved figures whenever the review reloads.
watch(
  () => props.platforms,
  (rows) => {
    inputs.value = Object.fromEntries(
      rows.map((row) => [row.platform, { amount: row.received ?? '', reference: row.reference ?? '' }]),
    )
  },
  { immediate: true },
)

function money(value: string | null): string {
  if (value === null) return '—'
  return Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

function differenceClass(value: string | null): string {
  if (value === null) return ''
  return Number(value) === 0 ? 'ok' : 'warn'
}

const hasOrders = computed(() => props.platforms.some((row) => row.orders > 0))

async function save(row: AggregatorPlatformRow) {
  const input = inputs.value[row.platform]
  if (!input || input.amount === '' || Number(input.amount) < 0) {
    error.value = `Enter the amount ${row.label} paid for this day.`

    return
  }
  saving.value = row.platform
  error.value = null
  notice.value = null
  try {
    await http.post('/v1/aggregators/settlements', {
      branch_id: props.branchId,
      date: props.date,
      platform: row.platform,
      received_amount: input.amount,
      reference: input.reference.trim() || null,
    })
    notice.value = `${row.label} settlement saved.`
    emit('saved')
  } catch (e) {
    const response = (e as { response?: { data?: { message?: string } } }).response
    error.value = response?.data?.message ?? 'Could not save the settlement.'
  } finally {
    saving.value = null
  }
}
</script>

<template>
  <section class="aggregator-settlements">
    <div class="aggregator-settlements__head">
      <h3>Online platforms: books vs received</h3>
      <p>
        Books are the platform orders for this day. Enter the amount each platform paid into the bank from its
        settlement report. The difference is usually commission and deductions.
      </p>
    </div>

    <VAlert
      v-if="error"
      type="error"
      variant="tonal"
      density="compact"
      class="mb-3"
    >
      {{ error }}
    </VAlert>
    <VAlert
      v-if="notice"
      type="success"
      variant="tonal"
      density="compact"
      class="mb-3"
      closable
      @click:close="notice = null"
    >
      {{ notice }}
    </VAlert>

    <p
      v-if="!hasOrders"
      class="aggregator-settlements__empty"
    >
      No online platform orders on this day.
    </p>

    <div
      v-for="row in platforms"
      v-else
      :key="row.platform"
      class="aggregator-settlements__row"
    >
      <div class="aggregator-settlements__name">
        <strong>{{ row.label }}</strong>
        <span>{{ row.orders }} orders</span>
      </div>
      <div class="aggregator-settlements__figure">
        <span>Books</span>
        <strong>{{ money(row.books) }}</strong>
      </div>
      <template v-if="!closed">
        <VTextField
          v-model="inputs[row.platform].amount"
          label="Received"
          type="number"
          density="compact"
          hide-details
          min="0"
          step="0.01"
          class="aggregator-settlements__input"
        />
        <VTextField
          v-model="inputs[row.platform].reference"
          label="Settlement ref (optional)"
          density="compact"
          hide-details
          class="aggregator-settlements__input"
        />
        <VBtn
          color="primary"
          size="small"
          :loading="saving === row.platform"
          :disabled="saving !== null && saving !== row.platform"
          @click="save(row)"
        >
          Save settlement
        </VBtn>
      </template>
      <template v-else>
        <div class="aggregator-settlements__figure">
          <span>Received</span>
          <strong>{{ money(row.received) }}</strong>
        </div>
        <div class="aggregator-settlements__figure">
          <span>Reference</span>
          <strong>{{ row.reference ?? '—' }}</strong>
        </div>
      </template>
      <div
        class="aggregator-settlements__figure"
        :class="differenceClass(row.difference)"
      >
        <span>Difference</span>
        <strong>{{ row.difference === null ? 'Not received' : money(row.difference) }}</strong>
      </div>
    </div>
  </section>
</template>

<style scoped>
.aggregator-settlements {
  border: 1px solid #e3ebe5;
  border-top: 3px solid rgb(var(--v-theme-secondary));
  border-radius: 12px;
  padding: 16px;
  margin-bottom: 16px;
  background: #fff;
}
.aggregator-settlements__head h3 {
  font-size: 1.05rem;
  font-weight: 650;
}
.aggregator-settlements__head p,
.aggregator-settlements__empty {
  color: rgb(var(--v-theme-on-surface), 0.7);
  font-size: 0.875rem;
  margin: 4px 0 12px;
}
.aggregator-settlements__row {
  display: grid;
  grid-template-columns: 1.1fr 1fr 1fr 1.4fr auto 1fr 1fr;
  gap: 12px;
  align-items: center;
  padding: 10px 0;
  border-top: 1px solid #edf2ee;
}
.aggregator-settlements__name {
  display: flex;
  flex-direction: column;
}
.aggregator-settlements__name span {
  font-size: 0.8rem;
  color: rgb(var(--v-theme-on-surface), 0.6);
}
.aggregator-settlements__figure {
  display: flex;
  flex-direction: column;
}
.aggregator-settlements__figure span {
  font-size: 0.75rem;
  color: rgb(var(--v-theme-on-surface), 0.6);
}
.aggregator-settlements__figure.ok strong {
  color: #18754d;
}
.aggregator-settlements__figure.warn strong {
  color: #b42a3b;
}
@media (max-width: 960px) {
  .aggregator-settlements__row {
    grid-template-columns: 1fr 1fr;
  }
}
</style>
