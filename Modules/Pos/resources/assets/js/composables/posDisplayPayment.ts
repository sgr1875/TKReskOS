import { reactive } from 'vue'

/**
 * The payment the cashier is taking right now, shown on the customer display. Only UPI needs the
 * second screen (it shows the QR for the amount); other methods leave this empty.
 */
export const posDisplayPayment = reactive<{ method: string | null; amount: number | null }>({
  method: null,
  amount: null,
})

export function setDisplayPayment(method: string | null, amount: number | null): void {
  posDisplayPayment.method = method
  posDisplayPayment.amount = method ? amount : null
}
