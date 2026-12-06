import { mount } from '@vue/test-utils'
import { reactive, ref } from 'vue'
import { describe, expect, it, vi } from 'vitest'
import Payments from './Payments.vue'
vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (key: string) => key }) }))
describe('payment reference visibility', () => {
  it('shows transaction references only for electronic payments and clears hidden values', async () => {
    const payment = reactive({
      method: 'cash',
      amount: 30,
      transaction_id: null as string | null,
      gift_card_code: null as string | null,
    })
    const wrapper = mount(Payments, {
      props: {
        form: { state: { payments: [payment] }, errors: ref({}), loading: ref(false) },
        meta: {
          paymentMethods: [
            { id: 'cash', name: 'Cash' },
            { id: 'card', name: 'Card' },
            { id: 'upi', name: 'UPI' },
            { id: 'bank_transfer', name: 'Bank transfer' },
            { id: 'mobile_wallet', name: 'Mobile wallet' },
            { id: 'gift_card', name: 'Gift card' },
          ],
          order: { currency: 'USD' },
        },
      },
      global: {
        stubs: {
          VRow: { template: '<div><slot /></div>' },
          VCol: { template: '<div><slot /></div>' },
          VBtn: { emits: ['click'], template: '<button type="button" @click="$emit(\'click\')"><slot /></button>' },
          VTextField: { props: ['prefix'], template: '<input />' },
        },
        directives: { 'decimal-en': {} },
      },
    })
    const pick = async (id: string) => {
      const label = { cash: 'Cash', card: 'Card', upi: 'UPI', bank_transfer: 'Bank transfer', mobile_wallet: 'Mobile wallet', gift_card: 'Gift card' }[id]!
      const button = wrapper.findAll('[data-payment-field="payments.0.method"] button').find((b) => b.text() === label)!
      await button.trigger('click')
      await wrapper.vm.$nextTick()
    }
    expect(wrapper.find('[data-payment-field="payments.0.transaction_id"]').exists()).toBe(false)
    for (const value of ['card', 'bank_transfer', 'mobile_wallet']) {
      await pick(value)
      expect(payment.method).toBe(value)
      expect(wrapper.find('[data-payment-field="payments.0.transaction_id"]').exists()).toBe(true)
    }
    payment.transaction_id = 'reference'
    await pick('gift_card')
    expect(payment.transaction_id).toBeNull()
    expect(wrapper.find('[data-payment-field="payments.0.gift_card_code"]').exists()).toBe(true)
    payment.gift_card_code = 'gift'
    await pick('cash')
    expect(payment.gift_card_code).toBeNull()
    expect(wrapper.find('[data-payment-field="payments.0.transaction_id"]').exists()).toBe(false)
    expect(wrapper.find('[data-payment-field="payments.0.gift_card_code"]').exists()).toBe(false)
    wrapper.unmount()
  })
})
