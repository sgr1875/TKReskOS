<script lang="ts" setup>
import type { UpiSettings } from '@/modules/setting/contracts/Settings.ts'
import { useI18n } from 'vue-i18n'
import { useForm } from '@/modules/core/composables/form.ts'
import { useSetting } from '@/modules/setting/composables/setting.ts'

const { t } = useI18n()
const { getSettings, update } = useSetting()

const form = useForm<UpiSettings>({
  upi_simulation_enabled: false,
  upi_payment_mode: 'upi_qr',
  upi_id: '',
  upi_environment: 'sandbox',
  upi_client_id: '',
  upi_client_version: '',
  upi_payee_name: '',
})

onMounted(async () => {
  const response: any = await getSettings('upi')
  if (response !== false) {
    Object.assign(form.state, response.settings)
  }
})

function submit() {
  form.submit(() => update('upi', form.state))
}
</script>

<template>
  <VForm @submit.prevent="submit">
    <VCard>
      <VCardText>
        <h3 class="mb-2">How customers pay by UPI</h3>
        <VRadioGroup v-model="form.state.upi_payment_mode" class="mb-4" :error-messages="form.errors.value?.upi_payment_mode">
          <VRadio label="UPI ID with dynamic QR: kiosk shows a QR for each order's amount; staff enter the customer's UPI transaction ID to confirm" value="upi_qr" />
          <VRadio label="PhonePe gateway (needs client credentials; not connected yet)" value="gateway" />
          <VRadio label="Paytm gateway (needs merchant ID and key; not connected yet)" value="paytm" />
        </VRadioGroup>

        <VTextField
          v-if="form.state.upi_payment_mode === 'upi_qr'"
          v-model="form.state.upi_id"
          class="mb-4"
          :error-messages="form.errors.value?.upi_id"
          hint="Example: yourname@okicici"
          label="UPI ID (receives the money)"
          max-width="420"
          persistent-hint
        />

        <h3 class="mb-2">Testing</h3>
        <p class="mb-4 text-medium-emphasis">
          Simulation stands in for a real payment: orders are recorded with a SIM-UPI reference. Turn it off once a real UPI ID or PhonePe is connected.
        </p>

        <VSwitch
          v-model="form.state.upi_simulation_enabled"
          color="primary"
          :error-messages="form.errors.value?.upi_simulation_enabled"
          label="Simulated UPI payment (test mode)"
          class="mb-4"
        />

        <VRow>
          <VCol cols="12" md="6">
            <VSelect
              v-model="form.state.upi_environment"
              :error-messages="form.errors.value?.upi_environment"
              :items="[{ title: 'Sandbox (testing)', value: 'sandbox' }, { title: 'Production (live money)', value: 'production' }]"
              label="PhonePe environment"
            />
          </VCol>
          <VCol cols="12" md="6">
            <VTextField
              v-model="form.state.upi_payee_name"
              :error-messages="form.errors.value?.upi_payee_name"
              label="Payee name shown to customer"
            />
          </VCol>
          <VCol cols="12" md="6">
            <VTextField
              v-model="form.state.upi_client_id"
              :error-messages="form.errors.value?.upi_client_id"
              label="PhonePe client ID"
            />
          </VCol>
          <VCol cols="12" md="6">
            <VTextField
              v-model="form.state.upi_client_version"
              :error-messages="form.errors.value?.upi_client_version"
              label="PhonePe client version"
            />
          </VCol>
        </VRow>

        <h3 class="mt-6 mb-2">Paytm</h3>
        <VRow>
          <VCol cols="12" md="6">
            <VSelect
              v-model="form.state.paytm_environment"
              :error-messages="form.errors.value?.paytm_environment"
              :items="[{ title: 'Staging (testing)', value: 'staging' }, { title: 'Production (live money)', value: 'production' }]"
              label="Paytm environment"
            />
          </VCol>
          <VCol cols="12" md="6">
            <VTextField
              v-model="form.state.paytm_mid"
              :error-messages="form.errors.value?.paytm_mid"
              label="Paytm merchant ID (MID)"
            />
          </VCol>
        </VRow>

        <VAlert class="mt-4" type="info" variant="tonal">
          The PhonePe and Paytm secret keys are not entered here. Keep them in the server's .env file (PHONEPE_CLIENT_SECRET, PHONEPE_WEBHOOK_SECRET, PAYTM_MERCHANT_KEY), so they are never stored in the database or shown in the browser.
        </VAlert>
      </VCardText>
    </VCard>

    <div class="mt-4">
      <VBtn
        :disabled="form.loading.value"
        :loading="form.loading.value"
        color="primary"
        prepend-icon="tabler-device-floppy"
        type="submit"
      >
        {{ t('admin::admin.buttons.save') }}
      </VBtn>
    </div>
  </VForm>
</template>
