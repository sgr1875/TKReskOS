<script lang="ts" setup>
import { ref, toRefs } from 'vue'
import { useI18n } from 'vue-i18n'
import { formatPrice } from '@/modules/core/utils/formatters.ts'
import RowLine from './RowLine.vue'

const props = defineProps<{
  order: Record<string, any>
  customerGivenAmount: number | string
  changeReturn: number | string
  currentTotalPaid: number
  finalDueAmount: number
  hasCashPayment: boolean
  form: Record<string, any>
  complementLoading?: boolean
  complementError?: string | null
}>()

const emit = defineEmits<{
  (e: 'close'): void
  (e: 'submit', value?: boolean): void
  (e: 'complement', value: { reason: string; pin: string }): void
  (e: 'set-active-input', value: string | null): void
}>()

const { t } = useI18n()
const { with_print } = toRefs(props.form.state)

const showComplement = ref(false)
const complementReason = ref('')
const complementPin = ref('')

function submitComplement() {
  emit('complement', { reason: complementReason.value.trim(), pin: complementPin.value })
}
</script>

<template>
  <div class="order-summary-wrapper">
    <VCardText class="order-summary-content">
      <h3 class="title">{{ t('order::orders.order_summary') }}</h3>
      <div class="amount-due-banner">
        <span>{{ t('order::orders.amount_due') }}</span>
        <strong>{{ order.due_amount.formatted }}</strong>
      </div>
      <div class="mt-4">
        <RowLine
          :title="t('order::orders.total_products')"
          :value="order.total_products"
        />
        <RowLine
          :title="t('order::orders.sub_total')"
          :value="order.sub_total.formatted"
        />
        <RowLine
          v-if="order.discount"
          :title="t('order::orders.discount')"
          :value="order.discount?.formatted"
        />
        <RowLine
          :title="t('order::orders.total_tax')"
          :value="order.total_tax.formatted"
        />
        <RowLine
          v-if="order.charge_total && order.charge_total.amount > 0"
          :title="t('order::orders.charge_total')"
          :value="order.charge_total.formatted"
        />
        <RowLine
          :title="t('order::orders.grand_total')"
          :value="order.grand_total.formatted"
          grand-total
        />
        <RowLine
          :title="t('order::orders.previously_paid')"
          :value="order.total_paid.formatted"
        />
        <RowLine
          :title="t('order::orders.paying_now')"
          :value="formatPrice(currentTotalPaid, order.currency, order.precision)"
        />
        <RowLine
          :title="t('order::orders.remaining_balance')"
          :value="formatPrice(finalDueAmount, order.currency, order.precision)"
        />
        <template v-if="hasCashPayment">
          <RowLine
            :title="t('order::orders.cash_received')"
            :value="formatPrice(customerGivenAmount || '0', order.currency, order.precision)"
          />
          <RowLine
            :title="t('order::orders.change_return')"
            :value="formatPrice(changeReturn || '0', order.currency, order.precision)"
            change-return
          />
        </template>
      </div>
    </VCardText>
    <div class="card-footer">
      <div class="d-flex justify-space-between ga-2 w-100">
        <VBtn
          :disabled="form.loading.value"
          class="payment-secondary-action"
          color="default"
          size="large"
          variant="outlined"
          @click="$emit('close')"
        >
          <VIcon
            icon="tabler-x"
            start
          />
          {{ t('admin::admin.buttons.cancel') }}
        </VBtn>
        <VBtn
          :disabled="form.loading.value"
          :loading="form.loading.value && !with_print"
          class="payment-secondary-action"
          color="default"
          size="large"
          variant="outlined"
          @click="$emit('submit')"
        >
          <VIcon
            icon="tabler-check"
            start
          />
          {{ t('order::orders.pay') }}
        </VBtn>
      </div>
      <div
        v-if="order.due_amount?.amount > 0"
        class="mt-3"
      >
        <VBtn
          v-if="!showComplement"
          block
          class="payment-secondary-action"
          color="default"
          prepend-icon="tabler-gift"
          size="large"
          variant="outlined"
          @click="showComplement = true"
        >
          {{ t('order::orders.complement') }}
        </VBtn>
        <div
          v-else
          class="complement-panel"
        >
          <p class="text-medium-emphasis text-body-2 mb-2">
            {{ t('order::orders.complement_hint') }}
          </p>
          <VTextField
            v-model="complementReason"
            :label="t('order::orders.complement_reason')"
            autofocus
            density="compact"
            maxlength="255"
            @focus="emit('set-active-input', null)"
          />
          <VTextField
            v-model="complementPin"
            :label="t('order::orders.complement_approval_pin')"
            autocomplete="new-password"
            density="compact"
            inputmode="numeric"
            maxlength="8"
            type="password"
            @focus="emit('set-active-input', null)"
          />
          <VAlert
            v-if="complementError"
            class="mb-2"
            density="compact"
            type="error"
            variant="tonal"
          >
            {{ complementError }}
          </VAlert>
          <div class="d-flex ga-2">
            <VBtn
              :disabled="complementLoading"
              color="default"
              variant="outlined"
              @click="showComplement = false"
            >
              {{ t('admin::admin.buttons.cancel') }}
            </VBtn>
            <VBtn
              block
              color="primary"
              :disabled="!complementReason.trim() || complementPin.length < 4 || complementLoading"
              :loading="complementLoading"
              @click="submitComplement"
            >
              {{ t('order::orders.save_complement') }}
            </VBtn>
          </div>
        </div>
      </div>
      <VBtn
        :disabled="form.loading.value"
        :loading="form.loading.value && with_print"
        block
        class="payment-print-action mt-3"
        color="primary"
        size="large"
        @click="$emit('submit', true)"
      >
        <VIcon
          icon="tabler-printer"
          start
        />
        {{ t('order::orders.pay_and_print') }}
      </VBtn>
    </div>
  </div>
</template>

<style lang="scss" scoped>
.amount-due-banner {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 14px 16px;
  margin-top: 16px;
  border-radius: 10px;
  background: rgba(var(--v-theme-primary), 0.09);
  border: 1px solid rgba(var(--v-theme-primary), 0.22);
  font-size: 13px;
  font-weight: 600;

  strong {
    font-size: 32px;
    font-weight: 750;
    line-height: 1.3;
    font-variant-numeric: tabular-nums;
  }
}

.order-summary-wrapper {
  display: flex;
  flex-direction: column;
  height: 100%;
  min-height: 0;
  background-color: transparent;
}

.order-summary-content {
  flex: 1;
  overflow-y: auto;
  padding: 24px;
}

.card-footer {
  padding: 20px 24px;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  align-items: center;
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  background-color: transparent;
}

.title {
  font-weight: bold;
  font-size: 20px;
}

.payment-secondary-action {
  flex: 1;
  min-width: 0;
}
</style>
