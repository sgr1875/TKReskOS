<script lang="ts" setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { formatPrice } from '@/modules/core/utils/formatters.ts'
import CalculatorDialog from './CalculatorDialog.vue'

const props = defineProps<{
  form: Record<string, any>
  meta: Record<string, any>
  hasCashPayment: boolean
  quickPayAmounts: number[]
  activeInputPath: string | null
}>()

defineEmits<{
  (e: 'set-active-input', path: string): void
  (e: 'keypad-input', key: string): void
  (e: 'quick-pay', amount: number): void
  (e: 'calculator-apply', amount: number): void
}>()

const { t } = useI18n()
const keypadButtons = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '.', '0', 'C']
const openCalculator = ref(false)

// Notes to hand back, largest first, for the change amount. Anything below the smallest note is shown as coins.
const NOTE_DENOMINATIONS = [500, 200, 100, 50, 20, 10]
const changeNotes = computed(() => {
  let remaining = Math.round((Number(props.form.state.change_return) || 0) * 100)
  const notes: { value: number; count: number }[] = []
  for (const value of NOTE_DENOMINATIONS) {
    const count = Math.floor(remaining / (value * 100))
    if (count > 0) {
      notes.push({ value, count })
      remaining -= count * value * 100
    }
  }
  return { notes, coins: remaining / 100 }
})
</script>

<template>
  <div class="payment-entry-tools">
    <section class="keypad-section">
      <div class="section-heading">
        <h4>{{ t('order::orders.numeric_keypad') }}</h4>
        <VBtn
          class="calculator-open-btn"
          :disabled="form.loading.value"
          variant="outlined"
          size="small"
          prepend-icon="tabler-calculator"
          @click="openCalculator = true"
        >
          {{ t('order::orders.calculator') }}
        </VBtn>
      </div>
      <div class="keypad-grid">
        <VBtn
          v-for="key in keypadButtons"
          :key="key"
          class="pad-btn"
          :class="{ 'pad-btn-clear': key === 'C' }"
          :disabled="form.loading.value"
          :color="key === 'C' ? 'error' : 'default'"
          variant="flat"
          @click="$emit('keypad-input', key)"
        >
          {{ key }}
        </VBtn>
      </div>
    </section>
    <section class="cash-section">
      <div class="section-heading">
        <h4>{{ t('order::orders.quick_pay') }}</h4>
      </div>
      <div class="quick-pay-grid">
        <VBtn
          v-for="amount in quickPayAmounts"
          :key="amount"
          class="quick-pay-btn"
          color="default"
          :disabled="form.loading.value"
          variant="flat"
          @click="$emit('quick-pay', amount)"
        >
          +{{ formatPrice(amount, meta.order?.currency, meta.order?.precision) }}
        </VBtn>
      </div>
      <template v-if="hasCashPayment">
        <VTextField
          v-model="form.state.customer_given_amount"
          v-decimal-en
          class="cash-received"
          data-payment-field="customer_given_amount"
          :error="!!form.errors.value?.customer_given_amount"
          :error-messages="form.errors.value?.customer_given_amount"
          hide-details="auto"
          :label="t('order::orders.cash_received')"
          :prefix="meta.order?.currency"
          :readonly="form.loading.value"
          @focus="$emit('set-active-input', 'customer_given_amount')"
        />
        <div
          class="change-return"
          data-payment-field="change_return"
          tabindex="-1"
          aria-live="polite"
        >
          <span>{{ t('order::orders.change_return') }}</span>
          <strong>
            {{
              formatPrice(
                form.state.change_return || '0',
                meta.order?.currency,
                meta.order?.precision,
              )
            }}
          </strong>
          <ul
            v-if="changeNotes.notes.length || changeNotes.coins > 0"
            class="change-notes"
            aria-label="Notes to hand back"
          >
            <li
              v-for="note in changeNotes.notes"
              :key="note.value"
              class="change-note"
            >
              <span class="change-note__value">{{ meta.order?.currency }} {{ note.value }}</span>
              <span class="change-note__count">× {{ note.count }}</span>
            </li>
            <li
              v-if="changeNotes.coins > 0"
              class="change-note change-note--coins"
            >
              <span class="change-note__value">Coins</span>
              <span class="change-note__count">{{ changeNotes.coins.toFixed(2) }}</span>
            </li>
          </ul>
          <p
            v-if="form.errors.value?.change_return"
            class="text-error"
          >
            {{ form.errors.value.change_return }}
          </p>
        </div>
      </template>
    </section>
  </div>
  <CalculatorDialog
    v-model="openCalculator"
    @apply="$emit('calculator-apply', $event)"
  />
</template>

<style lang="scss" scoped>
.payment-entry-tools {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 20px;
  margin-top: 24px;
}
.section-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  min-height: 36px;
  margin-bottom: 12px;
  h4 {
    font-size: 16px;
    font-weight: 700;
  }
}
.calculator-open-btn {
  font-size: 12px;
  border-color: rgba(var(--v-theme-on-surface), 0.2);
}
.keypad-grid,
.quick-pay-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
}
.keypad-grid {
  padding: 8px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  border-radius: 10px;
  background: rgba(var(--v-theme-on-surface), 0.015);
}
.pad-btn {
  height: 52px;
  min-width: 0;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  border-radius: 8px;
  font-size: 23px;
  font-weight: 600;
  background: rgba(var(--v-theme-on-surface), 0.045);
  color: rgb(var(--v-theme-on-surface));
}
.pad-btn-clear {
  background: rgba(var(--v-theme-error), 0.1) !important;
  color: rgb(var(--v-theme-error)) !important;
  border-color: rgba(var(--v-theme-error), 0.2);
}
.cash-section {
  padding-inline-start: 20px;
  border-inline-start: 1px solid rgba(var(--v-theme-on-surface), 0.12);
}
.quick-pay-btn {
  min-width: 0;
  padding-inline: 4px;
  height: 44px;
  border: 1px solid rgba(var(--v-theme-primary), 0.25);
  border-radius: 8px;
  font-size: 13px;
  font-weight: 700;
  background: rgba(var(--v-theme-primary), 0.12);
  color: rgb(var(--v-theme-on-surface));
}
.cash-received {
  margin-top: 24px;
}
.change-notes {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 8px 0 0;
  padding: 0;
  list-style: none;
}
.change-note {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 9px;
  border: 1px solid rgba(var(--v-theme-success), 0.35);
  border-radius: 7px;
  background: #fff;
  font-size: 13px;
  font-weight: 650;
  font-variant-numeric: tabular-nums;
}
.change-note__count {
  color: rgb(var(--v-theme-primary));
  font-weight: 750;
}
.change-note--coins {
  border-style: dashed;
}
.change-return {
  display: flex;
  flex-direction: column;
  gap: 2px;
  margin-top: 14px;
  padding: 10px 14px;
  border: 1px solid rgba(var(--v-theme-success), 0.25);
  border-radius: 9px;
  background: rgba(var(--v-theme-success), 0.1);
  font-size: 13px;
  strong {
    font-size: 26px;
    font-weight: 750;
  }
}
.quick-pay-btn.v-theme--dark {
  background: rgb(var(--v-theme-primary));
  color: var(--payment-primary-text) !important;
}
@media (max-width: 600px) {
  .payment-entry-tools {
    grid-template-columns: 1fr;
  }
  .cash-section {
    padding-inline-start: 0;
    border-inline-start: 0;
  }
}
</style>
