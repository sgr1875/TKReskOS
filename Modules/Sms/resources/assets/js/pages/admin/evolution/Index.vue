<script lang="ts" setup>
import * as api from '@/modules/sms/api/evolution.api.ts'
import type { EvolutionBranch, EvolutionSettings } from '@/modules/sms/api/evolution.api.ts'

const loading = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const notice = ref<string | null>(null)

const settings = reactive<EvolutionSettings & { api_key: string; access_token: string }>({
  enabled: false,
  provider: 'evolution',
  base_url: '',
  public_base_url: '',
  instance_name: '',
  api_key_set: false,
  phone_number_id: '',
  access_token_set: false,
  template_name: '',
  payment_template_name: '',
  template_language: 'en',
  api_version: 'v21.0',
  api_key: '',
  access_token: '',
})

const branches = ref<EvolutionBranch[]>([])

// Per-branch panel state: QR image, pairing code, live state and test number.
const panels = reactive<Record<number, { qr: string | null; pairing: string | null; state: string | null; testNumber: string; busy: boolean; message: string | null }>>({})

function panel(id: number) {
  if (!panels[id]) panels[id] = { qr: null, pairing: null, state: null, testNumber: '', busy: false, message: null }

  return panels[id]!
}

function applyOverview(body: { settings: EvolutionSettings; branches: EvolutionBranch[] }) {
  Object.assign(settings, body.settings, { api_key: '', access_token: '' })
  branches.value = body.branches
}

function errorText(e: any): string {
  return e?.response?.data?.message ?? e?.message ?? 'Something went wrong.'
}

async function load() {
  loading.value = true
  error.value = null
  try {
    applyOverview((await api.evolutionOverview()).data.body)
    // Show each connected number's live state on load, so a paired instance is not shown as blank.
    await Promise.allSettled(
      branches.value
        .filter((b) => b.instance_name)
        .map(async (b) => {
          panel(b.id).state = (await api.evolutionStatus(b.id)).data.body.state
        }),
    )
  } catch (e) {
    error.value = errorText(e)
  } finally {
    loading.value = false
  }
}

async function save() {
  saving.value = true
  error.value = null
  notice.value = null
  try {
    const payload: Record<string, unknown> = { ...settings }
    delete payload.api_key_set
    delete payload.access_token_set
    if (!settings.api_key) delete payload.api_key
    if (!settings.access_token) delete payload.access_token
    applyOverview((await api.saveEvolutionSettings(payload as any)).data.body)
    notice.value = 'WhatsApp settings saved.'
  } catch (e) {
    error.value = errorText(e)
  } finally {
    saving.value = false
  }
}

async function run(id: number, action: () => Promise<void>) {
  const p = panel(id)
  p.busy = true
  p.message = null
  try {
    await action()
  } catch (e) {
    p.message = errorText(e)
  } finally {
    p.busy = false
  }
}

const createInstance = (id: number) => run(id, async () => {
  const body = (await api.createEvolutionInstance(id)).data.body
  Object.assign(panel(id), { qr: body.qr, pairing: body.pairing_code, state: 'connecting' })
  branches.value = branches.value.map((b) => (b.id === id ? { ...b, instance_name: body.instance_name } : b))
})

const refreshQr = (id: number) => run(id, async () => {
  const body = (await api.evolutionConnect(id)).data.body
  Object.assign(panel(id), { qr: body.qr, pairing: body.pairing_code, state: body.state })
})

const checkStatus = (id: number) => run(id, async () => {
  panel(id).state = (await api.evolutionStatus(id)).data.body.state
})

const logout = (id: number) => run(id, async () => {
  await api.evolutionLogout(id)
  Object.assign(panel(id), { qr: null, pairing: null, state: 'close' })
})

const sendTest = (id: number) => run(id, async () => {
  const p = panel(id)
  await api.evolutionTest(id, `91${p.testNumber.replace(/\D/g, '')}`)
  p.message = 'Test message sent.'
})

const providerLabel = computed(() => (settings.provider === 'evolution' ? 'Evolution API' : 'Meta Cloud API'))

onMounted(load)
</script>

<template>
  <div class="evolution-workspace">
    <header class="mb-4">
      <h1 class="text-h5 font-weight-bold">WhatsApp</h1>
      <p class="text-body-2 text-medium-emphasis">
        Connect each branch's WhatsApp number, and set how the takeaway ready alert and payment note are sent.
        Active provider: {{ providerLabel }}.
      </p>
    </header>

    <VAlert v-if="error" type="error" variant="tonal" class="mb-4" closable @click:close="error = null">{{ error }}</VAlert>
    <VAlert v-if="notice" type="success" variant="tonal" class="mb-4" closable @click:close="notice = null">{{ notice }}</VAlert>

    <VCard class="mb-6" :loading="loading">
      <VCardTitle class="pt-4">Connection</VCardTitle>
      <VCardText>
        <VRow>
          <VCol cols="12" md="6">
            <VSwitch v-model="settings.enabled" color="success" label="Send WhatsApp messages" density="comfortable" />
          </VCol>
          <VCol cols="12" md="6">
            <VSelect
              v-model="settings.provider"
              :items="[{ title: 'Evolution API (testing)', value: 'evolution' }, { title: 'Meta WhatsApp Cloud API', value: 'meta_cloud' }]"
              label="Provider"
            />
          </VCol>
        </VRow>

        <template v-if="settings.provider === 'evolution'">
          <VRow>
            <VCol cols="12" md="6">
              <VTextField v-model="settings.base_url" label="Evolution server URL" placeholder="https://evo.example.com" />
            </VCol>
            <VCol cols="12" md="6">
              <VTextField
                v-model="settings.public_base_url"
                label="Public address for order links"
                placeholder="https://your-public-domain.example"
                hint="Customers open their order status from this address, so it must be reachable from their phones (not localhost)."
                persistent-hint
              />
            </VCol>
            <VCol cols="12" md="6">
              <VTextField
                v-model="settings.api_key"
                label="Global API key"
                type="password"
                autocomplete="new-password"
                :placeholder="settings.api_key_set ? 'Saved. Leave blank to keep it.' : 'Paste the key'"
              />
            </VCol>
          </VRow>
          <VRow>
            <VCol cols="12" md="6">
              <VTextField v-model="settings.instance_name" label="Shared instance (fallback)" hint="Used by branches with no instance of their own." persistent-hint />
            </VCol>
          </VRow>
        </template>

        <template v-else>
          <VRow>
            <VCol cols="12" md="6">
              <VTextField v-model="settings.phone_number_id" label="Phone number ID" />
            </VCol>
            <VCol cols="12" md="6">
              <VTextField
                v-model="settings.access_token"
                label="Access token"
                type="password"
                autocomplete="new-password"
                :placeholder="settings.access_token_set ? 'Saved. Leave blank to keep it.' : 'Paste the token'"
              />
            </VCol>
          </VRow>
          <VRow>
            <VCol cols="12" md="3">
              <VTextField v-model="settings.template_name" label="Ready template" hint="Approved template, one body variable (order number)." persistent-hint />
            </VCol>
            <VCol cols="12" md="3">
              <VTextField v-model="settings.payment_template_name" label="Payment template" hint="Approved template, two variables (order, amount)." persistent-hint />
            </VCol>
            <VCol cols="12" md="3">
              <VTextField v-model="settings.template_language" label="Template language" />
            </VCol>
            <VCol cols="12" md="3">
              <VTextField v-model="settings.api_version" label="API version" />
            </VCol>
          </VRow>
        </template>
      </VCardText>
      <VCardActions class="px-4 pb-4">
        <VSpacer />
        <VBtn color="primary" :loading="saving" @click="save">Save settings</VBtn>
      </VCardActions>
    </VCard>

    <VCard v-if="settings.provider === 'evolution'">
      <VCardTitle class="pt-4">Branch numbers</VCardTitle>
      <VCardText>
        <p class="text-body-2 text-medium-emphasis mb-4">
          Each branch has its own Evolution instance, which is one WhatsApp number. Create the instance, then scan the QR code with that
          number's WhatsApp (Linked devices).
        </p>

        <VExpansionPanels variant="accordion">
          <VExpansionPanel v-for="branch in branches" :key="branch.id">
            <VExpansionPanelTitle>
              {{ branch.name }}
              <VChip v-if="branch.instance_name" size="small" class="ml-3" variant="tonal">{{ branch.instance_name }}</VChip>
              <VChip v-else size="small" class="ml-3" variant="tonal" color="warning">No instance</VChip>
              <VChip v-if="panel(branch.id).state" size="small" class="ml-3" :color="panel(branch.id).state === 'open' ? 'success' : 'default'">
                {{ panel(branch.id).state }}
              </VChip>
            </VExpansionPanelTitle>
            <VExpansionPanelText>
              <div class="d-flex flex-wrap ga-2 mb-4">
                <VBtn v-if="!branch.instance_name" color="primary" :loading="panel(branch.id).busy" @click="createInstance(branch.id)">
                  Create instance
                </VBtn>
                <VBtn v-else-if="panel(branch.id).state !== 'open'" variant="tonal" :loading="panel(branch.id).busy" @click="refreshQr(branch.id)">Show QR code</VBtn>
                <VChip v-else color="success" variant="flat" class="align-self-center">Connected</VChip>
                <VBtn v-if="branch.instance_name" variant="text" :loading="panel(branch.id).busy" @click="checkStatus(branch.id)">Check status</VBtn>
                <VBtn v-if="branch.instance_name" variant="text" color="error" :loading="panel(branch.id).busy" @click="logout(branch.id)">Log out number</VBtn>
              </div>

              <div v-if="panel(branch.id).qr" class="mb-4">
                <img :src="panel(branch.id).qr!" alt="WhatsApp pairing QR code" width="240" height="240" style="background: #fff; padding: 8px; border-radius: 8px" />
                <div v-if="panel(branch.id).pairing" class="text-body-2 mt-2">Pairing code: <strong>{{ panel(branch.id).pairing }}</strong></div>
              </div>

              <div v-if="branch.instance_name" class="d-flex flex-wrap align-center ga-2">
                <VTextField v-model="panel(branch.id).testNumber" label="Test number" prefix="+91" inputmode="numeric" maxlength="10" placeholder="10-digit mobile" density="compact" style="max-width: 260px" hide-details />
                <VBtn variant="tonal" :disabled="panel(branch.id).testNumber.length !== 10" :loading="panel(branch.id).busy" @click="sendTest(branch.id)">Send test message</VBtn>
              </div>

              <VAlert v-if="panel(branch.id).message" type="info" variant="tonal" class="mt-3" density="compact">{{ panel(branch.id).message }}</VAlert>
            </VExpansionPanelText>
          </VExpansionPanel>
        </VExpansionPanels>
      </VCardText>
    </VCard>
  </div>
</template>
