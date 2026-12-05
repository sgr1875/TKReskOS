<script lang="ts" setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import SimpleEditor from '@/modules/core/components/Form/SimpleEditor.vue'
import {
  approveRider, createRider, deleteRider, fetchRiderDocument, getDeliverySettings, getFirstBranchId, getIncentiveRules,
  getMessageTemplates, listRiders, previewMessageTemplate, rejectRider, resetMessageTemplate, saveDeliverySettings,
  saveIncentiveRules, saveMessageTemplate, sendRiderStats, updateRider,
} from '@/modules/delivery/api/delivery.api.ts'

const toast = useToast()
const branchId = ref(0)
const riders = ref<any[]>([])
const emptyForm = () => ({
  name: '', gender: '', phone: '', pin: '', aadhaar_number: '', pan_number: '', license_number: '',
  aadhaar_image: null as File | null, pan_image: null as File | null, license_image: null as File | null,
})
const form = ref(emptyForm())

/** First validation message from the server, else the general message. */
function errorText(e: any, fallback: string): string {
  const errors = e?.response?.data?.errors
  const first = errors ? Object.values(errors)[0] : null
  return (Array.isArray(first) ? first[0] : null) || e?.response?.data?.message || fallback
}

const genderItems = [
  { title: 'Male', value: 'male' },
  { title: 'Female', value: 'female' },
  { title: 'Other', value: 'other' },
]
const genderLabels: Record<string, string> = { male: 'Male', female: 'Female', other: 'Other' }

const statusLabels: Record<string, string> = {
  documents_pending: 'Signing up',
  pending_review: 'Documents to check',
  approved: 'Approved',
  rejected: 'Rejected',
}
const statusColors: Record<string, string> = {
  documents_pending: 'default',
  pending_review: 'warning',
  approved: 'success',
  rejected: 'error',
}

const tableHeaders = [
  { title: 'Driver', key: 'name', sortable: true },
  { title: 'Gender', key: 'gender', sortable: true },
  { title: 'Tier', key: 'tier', sortable: true },
  { title: 'Rides (all time)', key: 'rides_count', align: 'center' as const, sortable: true },
  { title: 'Today · Week · Month', key: 'progress', sortable: false },
  { title: 'Status', key: 'status', sortable: false },
  { title: 'Duty', key: 'duty', sortable: false },
  { title: '', key: 'actions', sortable: false, align: 'end' as const },
]

/** Branch-wide targets and bonuses. Applies to every driver. */
const incentives = ref({
  daily_target: 0, daily_bonus: 0, weekly_target: 0, weekly_bonus: 0, monthly_target: 0, monthly_bonus: 0,
})

// WhatsApp message templates (WYSIWYG editor)
const messageTemplates = ref<any[]>([])
const selectedKey = ref('')
const editorBody = ref('')
const editorRef = ref<any>(null)
const previewText = ref('')
const savingTemplate = ref(false)
const currentTemplate = computed(() => messageTemplates.value.find(t => t.key === selectedKey.value))

const reviewOpen = ref(false)
const reviewing = ref<any>(null)
const rejectReason = ref('')

const editOpen = ref(false)
const editForm = ref({ id: 0, name: '', gender: '', phone: '', tier: 'auto', pin: '' })

const settings = ref({
  fee_mode: 'km',
  min_order: 0,
  base_km: 2,
  base_fee: 20,
  per_km_fee: 8,
  max_km: 10,
  cod_enabled: false,
  driver_fee_per_delivery: 0,
  areasText: '',
})

const modeItems = [
  { title: 'By kilometres (from the branch)', value: 'km' },
  { title: 'By area (pincode)', value: 'area' },
]

async function loadRiders() {
  riders.value = await listRiders(branchId.value)
}

async function addRider() {
  const f = form.value
  if (!f.name || !f.phone || !/^\d{4}$/.test(f.pin)) {
    return toast.error('Enter a name, phone and a 4-digit PIN.')
  }
  if (!f.gender) return toast.error('Select the driver\'s gender.')
  if (!f.aadhaar_image || !f.pan_image || !f.license_image) {
    return toast.error('Add the Aadhaar, PAN and driving licence photos.')
  }
  const body = new FormData()
  body.append('branch_id', String(branchId.value))
  body.append('name', f.name)
  body.append('gender', f.gender)
  body.append('phone', f.phone)
  body.append('pin', f.pin)
  body.append('aadhaar_number', f.aadhaar_number)
  body.append('pan_number', f.pan_number)
  body.append('license_number', f.license_number)
  body.append('aadhaar_image', f.aadhaar_image)
  body.append('pan_image', f.pan_image)
  body.append('license_image', f.license_image)
  try {
    await createRider(body)
    form.value = emptyForm()
    toast.success('Driver added and approved.')
    loadRiders()
  } catch (e: any) {
    toast.error(errorText(e, 'Could not add driver.'))
  }
}

function openEdit(r: any) {
  editForm.value = {
    id: r.id,
    name: r.name,
    gender: r.gender || '',
    phone: r.phone,
    tier: r.tier_manual ? r.tier : 'auto',
    pin: '',
  }
  editOpen.value = true
}

async function saveEdit() {
  const f = editForm.value
  if (!f.name.trim()) return toast.error('Enter the driver\'s name.')
  if (f.pin && !/^\d{4}$/.test(f.pin)) return toast.error('A new PIN must be 4 digits.')
  const payload: Record<string, unknown> = {
    name: f.name.trim(),
    phone: f.phone.trim(),
    tier: f.tier,
  }
  if (f.gender) payload.gender = f.gender
  if (f.pin) payload.pin = f.pin
  try {
    await updateRider(f.id, payload)
    toast.success('Driver saved.')
    editOpen.value = false
    loadRiders()
  } catch (e: any) {
    toast.error(errorText(e, 'Could not save this driver.'))
  }
}

async function loadIncentives() {
  incentives.value = { ...incentives.value, ...(await getIncentiveRules(branchId.value)) }
}

async function saveIncentives() {
  const v = incentives.value
  const nums = [v.daily_target, v.daily_bonus, v.weekly_target, v.weekly_bonus, v.monthly_target, v.monthly_bonus].map(Number)
  if (nums.some(n => !(n >= 0))) return toast.error('Targets and bonuses cannot be negative.')
  try {
    await saveIncentiveRules({ branch_id: branchId.value, ...Object.fromEntries(Object.keys(v).map(k => [k, Number((v as any)[k])])) })
    toast.success('Incentive rules saved. They apply to all drivers.')
    loadIncentives()
  } catch (e: any) {
    toast.error(errorText(e, 'Could not save the incentive rules.'))
  }
}

async function loadMessageTemplates() {
  messageTemplates.value = await getMessageTemplates()
  if (!messageTemplates.value.some(t => t.key === selectedKey.value)) {
    selectedKey.value = messageTemplates.value[0]?.key ?? ''
  }
  syncEditorFromTemplate()
}

function syncEditorFromTemplate() {
  editorBody.value = currentTemplate.value?.body ?? ''
  previewText.value = ''
}

function insertVariable(token: string) {
  editorRef.value?.insertToken(token)
}

async function previewTemplate() {
  try {
    previewText.value = await previewMessageTemplate(selectedKey.value, editorBody.value)
  } catch (e: any) {
    toast.error(errorText(e, 'Could not build the preview.'))
  }
}

async function saveTemplate() {
  savingTemplate.value = true
  try {
    await saveMessageTemplate(selectedKey.value, editorBody.value)
    toast.success('Message saved. Drivers get it from now on.')
    await loadMessageTemplates()
  } catch (e: any) {
    toast.error(errorText(e, 'Could not save the message.'))
  } finally {
    savingTemplate.value = false
  }
}

async function resetTemplate() {
  try {
    await resetMessageTemplate(selectedKey.value)
    toast.success('Default message restored.')
    await loadMessageTemplates()
  } catch (e: any) {
    toast.error(errorText(e, 'Could not restore the default.'))
  }
}

watch(selectedKey, () => syncEditorFromTemplate())

async function toggle(r: any) {
  try {
    await updateRider(r.id, { is_active: !r.is_active })
    toast.success(r.is_active ? 'Driver disabled. They cannot sign in or receive deliveries.' : 'Driver enabled.')
    loadRiders()
  } catch (e: any) {
    toast.error(errorText(e, 'Could not update this driver.'))
  }
}

async function toggleOnline(r: any) {
  try {
    await updateRider(r.id, { is_online: !r.is_online })
    toast.success(r.is_online ? `${r.name} is now off duty. Their shift summary is on its way to WhatsApp.` : `${r.name} is now on duty.`)
    loadRiders()
  } catch (e: any) {
    toast.error(errorText(e, 'Could not change duty status.'))
  }
}

async function sendNumbers(r: any) {
  try {
    await sendRiderStats(r.id)
    toast.success(`Numbers sent to ${r.name} on WhatsApp.`)
  } catch (e: any) {
    toast.error(errorText(e, 'Could not send the numbers.'))
  }
}

async function removeRider(r: any) {
  if (!window.confirm(`Delete ${r.name}? Their documents are removed. Past deliveries stay in the history.`)) return
  try {
    await deleteRider(r.id)
    toast.success('Driver deleted.')
    reviewOpen.value = false
    editOpen.value = false
    loadRiders()
  } catch (e: any) {
    toast.error(errorText(e, 'Could not delete this driver.'))
  }
}

function onFile(field: 'aadhaar_image' | 'pan_image' | 'license_image', files: File[] | File | null) {
  form.value[field] = Array.isArray(files) ? (files[0] ?? null) : files
}

function openReview(r: any) {
  reviewing.value = r
  rejectReason.value = ''
  reviewOpen.value = true
}

async function openDocument(type: 'aadhaar' | 'pan' | 'license') {
  // Open the window first, while the click is still a user gesture, so the browser does not block it.
  const win = window.open('', '_blank')
  try {
    const blob = await fetchRiderDocument(reviewing.value.id, type)
    if (win) win.location.href = URL.createObjectURL(blob)
  } catch {
    win?.close()
    toast.error('Could not open this document.')
  }
}

async function approve() {
  try {
    await approveRider(reviewing.value.id)
    toast.success('Driver approved. They have been told on WhatsApp.')
    reviewOpen.value = false
    loadRiders()
  } catch (e: any) {
    toast.error(e?.response?.data?.message || 'Could not approve this driver.')
  }
}

async function reject() {
  if (rejectReason.value.trim().length < 3) return toast.error('Write a reason for the driver (at least 3 characters).')
  try {
    await rejectRider(reviewing.value.id, rejectReason.value.trim())
    toast.success('Application rejected. The driver has been told on WhatsApp.')
    reviewOpen.value = false
    loadRiders()
  } catch (e: any) {
    toast.error(e?.response?.data?.message || 'Could not reject this application.')
  }
}

function parseAreas(text: string) {
  return text.split('\n').map(l => l.trim()).filter(Boolean).map((line) => {
    const [name, pincodes, fee] = line.split('|').map(x => (x || '').trim())
    return { name, pincodes, fee: Number(fee) }
  })
}

async function loadSettings() {
  const s = await getDeliverySettings(branchId.value)
  settings.value = {
    fee_mode: s.fee_mode,
    min_order: Number(s.min_order),
    base_km: Number(s.base_km),
    base_fee: Number(s.base_fee),
    per_km_fee: Number(s.per_km_fee),
    max_km: Number(s.max_km),
    cod_enabled: !!s.cod_enabled,
    driver_fee_per_delivery: Number(s.driver_fee_per_delivery || 0),
    areasText: (s.areas || []).map((a: any) => `${a.name} | ${a.pincodes} | ${a.fee}`).join('\n'),
  }
}

async function saveSettings() {
  const areas = parseAreas(settings.value.areasText)
  if (settings.value.fee_mode === 'area' && areas.some(a => !a.name || !a.pincodes || !(a.fee >= 0))) {
    return toast.error('Each area needs a name, pincodes and a fee.')
  }
  try {
    await saveDeliverySettings({
      branch_id: branchId.value,
      fee_mode: settings.value.fee_mode,
      min_order: settings.value.min_order,
      base_km: settings.value.base_km,
      base_fee: settings.value.base_fee,
      per_km_fee: settings.value.per_km_fee,
      max_km: settings.value.max_km,
      cod_enabled: settings.value.cod_enabled,
      driver_fee_per_delivery: settings.value.driver_fee_per_delivery,
      areas,
    })
    toast.success('Delivery settings saved.')
    loadSettings()
  } catch (e: any) {
    toast.error(e?.response?.data?.message || 'Could not save settings.')
  }
}

onMounted(async () => {
  branchId.value = await getFirstBranchId()
  await Promise.all([loadRiders(), loadSettings(), loadIncentives(), loadMessageTemplates()])
})
</script>

<template>
  <div>
    <h4 class="text-h4 mb-4">Drivers and delivery fees</h4>

    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardTitle>Drivers ({{ riders.length }})</VCardTitle>
          <VDataTable :headers="tableHeaders" :items="riders" item-value="id" density="comfortable" hover>
            <template #no-data>
              <div class="text-medium-emphasis pa-4">No drivers yet. Add one below.</div>
            </template>

            <template #item.name="{ item }">
              <div>
                <strong>{{ item.name }}</strong>
                <div class="text-caption text-medium-emphasis">{{ item.phone }}</div>
              </div>
            </template>

            <template #item.gender="{ item }">
              {{ item.gender ? genderLabels[item.gender] : '—' }}
            </template>

            <template #item.tier="{ item }">
              <div class="d-flex align-center gap-1">
                <VChip size="small" :color="item.tier === 'golden' ? 'amber-darken-2' : 'blue-grey'" variant="flat">
                  {{ item.tier === 'golden' ? 'Golden' : 'Silver' }}
                </VChip>
                <span v-if="item.tier_manual" class="text-caption text-medium-emphasis" title="Set by hand; the automatic rule is off">pinned</span>
              </div>
            </template>

            <template #item.progress="{ item }">
              <div v-if="item.onboarding_status === 'approved' && item.progress" class="d-grid" style="min-width: 220px">
                <div
                  v-for="k in ['daily', 'weekly', 'monthly']"
                  :key="k"
                  class="d-flex align-center gap-2 text-body-2"
                >
                  <span style="width: 50px" class="text-medium-emphasis">{{ { daily: 'Today', weekly: 'Week', monthly: 'Month' }[k] }}</span>
                  <template v-if="item.progress[k].target > 0">
                    <span style="width: 64px"><strong>{{ item.progress[k].orders }}</strong> / {{ item.progress[k].target }}</span>
                    <VProgressLinear :model-value="item.progress[k].percent" height="5" rounded :color="item.progress[k].achieved ? 'success' : 'warning'" style="max-width: 90px" />
                    <span v-if="item.progress[k].achieved" class="text-success">✓</span>
                  </template>
                  <span v-else class="text-medium-emphasis">no target</span>
                </div>
              </div>
              <span v-else class="text-medium-emphasis">—</span>
            </template>

            <template #item.status="{ item }">
              <VChip v-if="item.onboarding_status !== 'approved'" size="small" :color="statusColors[item.onboarding_status]">
                {{ statusLabels[item.onboarding_status] }}
              </VChip>
              <VChip v-else size="small" :color="item.is_active ? 'success' : 'default'">
                {{ item.is_active ? 'Active' : 'Disabled' }}
              </VChip>
            </template>

            <template #item.duty="{ item }">
              <VChip v-if="item.onboarding_status === 'approved'" size="small" :color="item.is_online ? 'info' : 'default'" variant="outlined">
                {{ item.is_online ? 'On duty' : 'Off duty' }}
              </VChip>
              <span v-else class="text-medium-emphasis">—</span>
            </template>

            <template #item.actions="{ item }">
              <div class="d-flex gap-1 justify-end flex-nowrap">
                <VBtn v-if="item.onboarding_status !== 'approved'" size="small" variant="tonal" color="primary" @click="openReview(item)">Review</VBtn>
                <template v-else>
                  <VBtn size="small" variant="tonal" @click="toggleOnline(item)">{{ item.is_online ? 'Set off duty' : 'Set on duty' }}</VBtn>
                  <VBtn size="small" variant="text" @click="sendNumbers(item)">Send numbers</VBtn>
                </template>
                <VBtn size="small" variant="text" @click="openEdit(item)">Edit</VBtn>
                <VBtn size="small" variant="text" @click="toggle(item)">{{ item.is_active ? 'Disable' : 'Enable' }}</VBtn>
                <VBtn size="small" variant="text" color="error" @click="removeRider(item)">Delete</VBtn>
              </div>
            </template>
          </VDataTable>
        </VCard>
      </VCol>
    </VRow>

    <VRow class="mt-2">
      <VCol cols="12">
        <VCard>
          <VCardTitle>Incentive rules (all drivers)</VCardTitle>
          <VCardText>
            <p class="text-body-2 text-medium-emphasis mb-3">
              Targets count each driver's completed orders in India time. A driver who reaches both the weekly and the monthly target
              becomes a Golden Rider Partner and gets first pick of new orders. Set a target to 0 to switch that rule off.
            </p>
            <VRow>
              <VCol cols="12" md="4"><VTextField v-model.number="incentives.daily_target" type="number" min="0" label="Daily target (orders)" /></VCol>
              <VCol cols="12" md="4"><VTextField v-model.number="incentives.daily_bonus" type="number" min="0" label="Daily bonus (Rs)" /></VCol>
              <VCol cols="12" md="4"></VCol>
              <VCol cols="12" md="4"><VTextField v-model.number="incentives.weekly_target" type="number" min="0" label="Weekly target (orders)" /></VCol>
              <VCol cols="12" md="4"><VTextField v-model.number="incentives.weekly_bonus" type="number" min="0" label="Weekly bonus (Rs)" /></VCol>
              <VCol cols="12" md="4"></VCol>
              <VCol cols="12" md="4"><VTextField v-model.number="incentives.monthly_target" type="number" min="0" label="Monthly target (orders)" /></VCol>
              <VCol cols="12" md="4"><VTextField v-model.number="incentives.monthly_bonus" type="number" min="0" label="Monthly bonus (Rs)" /></VCol>
            </VRow>
            <VBtn color="primary" class="mt-2" @click="saveIncentives">Save incentive rules</VBtn>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardItem>
            <VCardTitle>WhatsApp messages to drivers</VCardTitle>
            <template #subtitle>Edit the text with the toolbar. Click a variable to insert it. Drivers get the message on WhatsApp.</template>
          </VCardItem>
          <VCardText>
            <VRow>
              <VCol cols="12" md="5">
                <VSelect
                  v-model="selectedKey"
                  :items="messageTemplates.map(t => ({ title: t.label + (t.customised ? ' (edited)' : ''), value: t.key }))"
                  item-title="title"
                  item-value="value"
                  label="Message"
                />
              </VCol>
              <VCol cols="12" md="7" class="d-flex align-center flex-wrap gap-2">
                <span class="text-body-2 text-medium-emphasis me-1">Variables:</span>
                <VChip
                  v-for="v in currentTemplate?.variables ?? []"
                  :key="v.token"
                  size="small"
                  variant="outlined"
                  :title="v.description"
                  @click="insertVariable(v.token)"
                >
                  {{ v.token }}
                </VChip>
              </VCol>
            </VRow>

            <p class="text-body-2 text-medium-emphasis mt-2 mb-3">{{ currentTemplate?.description }}</p>

            <SimpleEditor
              ref="editorRef"
              v-model="editorBody"
              label="Message body"
            />

            <div class="d-flex flex-wrap gap-2 mt-4">
              <VBtn color="primary" :loading="savingTemplate" @click="saveTemplate">Save message</VBtn>
              <VBtn variant="outlined" @click="previewTemplate">Preview on WhatsApp</VBtn>
              <VBtn variant="text" :disabled="!currentTemplate?.customised" @click="resetTemplate">Restore default</VBtn>
            </div>

            <div v-if="previewText" class="mt-4">
              <div class="text-subtitle-2 mb-1">Preview (sample values)</div>
              <pre class="pa-3 rounded" style="white-space: pre-wrap; background: rgba(var(--v-theme-on-surface), 0.04); font-family: inherit;">{{ previewText }}</pre>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VRow class="mt-2">
      <VCol cols="12" md="5">
        <VCard>
          <VCardTitle>Add driver</VCardTitle>
          <VCardText class="d-grid gap-3">
            <VTextField v-model="form.name" label="Name" />
            <VSelect v-model="form.gender" label="Gender" :items="genderItems" item-title="title" item-value="value" />
            <VTextField v-model="form.phone" label="Phone" inputmode="tel" />
            <VTextField v-model="form.pin" label="4-digit PIN" maxlength="4" inputmode="numeric" />
            <VTextField v-model="form.aadhaar_number" label="Aadhaar number (12 digits)" inputmode="numeric" maxlength="14" />
            <VFileInput :model-value="form.aadhaar_image ? [form.aadhaar_image] : []" label="Aadhaar photo" accept="image/*" prepend-icon="" variant="outlined" @update:model-value="(f: any) => onFile('aadhaar_image', f)" />
            <VTextField v-model="form.pan_number" label="PAN number" maxlength="10" style="text-transform: uppercase" />
            <VFileInput :model-value="form.pan_image ? [form.pan_image] : []" label="PAN card photo" accept="image/*" prepend-icon="" variant="outlined" @update:model-value="(f: any) => onFile('pan_image', f)" />
            <VTextField v-model="form.license_number" label="Driving licence number" maxlength="24" style="text-transform: uppercase" />
            <VFileInput :model-value="form.license_image ? [form.license_image] : []" label="Driving licence photo" accept="image/*" prepend-icon="" variant="outlined" @update:model-value="(f: any) => onFile('license_image', f)" />
            <VBtn color="primary" @click="addRider">Add driver</VBtn>
            <p class="text-body-2 text-medium-emphasis">A driver added here is approved straight away. They sign in to the driver app with this phone and PIN.</p>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="7">
        <VCard>
          <VCardTitle>Delivery fee and website</VCardTitle>
          <VCardText>
            <VRow>
              <VCol cols="12">
                <VSelect v-model="settings.fee_mode" :items="modeItems" item-title="title" item-value="value" label="Fee charged by" />
              </VCol>
              <VCol cols="12" md="6">
                <VTextField v-model.number="settings.min_order" type="number" min="0" label="Minimum order (Rs)" />
              </VCol>
              <VCol cols="12" md="6">
                <VTextField v-model.number="settings.driver_fee_per_delivery" type="number" min="0" label="Driver earning per delivered order (Rs)" hint="Flat amount paid to the driver for each delivered order. 0 = no earnings." persistent-hint />
              </VCol>
              <VCol cols="12" md="6">
                <VSelect
                  v-model="settings.cod_enabled"
                  :items="[{ title: 'Off (UPI only)', value: false }, { title: 'On', value: true }]"
                  item-title="title"
                  item-value="value"
                  label="Cash on delivery on the website"
                />
              </VCol>
              <template v-if="settings.fee_mode === 'km'">
                <VCol cols="12" md="6"><VTextField v-model.number="settings.base_km" type="number" min="0" step="0.5" label="Base distance (km)" /></VCol>
                <VCol cols="12" md="6"><VTextField v-model.number="settings.base_fee" type="number" min="0" label="Base fee (Rs)" /></VCol>
                <VCol cols="12" md="6"><VTextField v-model.number="settings.per_km_fee" type="number" min="0" label="Extra per km (Rs)" /></VCol>
                <VCol cols="12" md="6"><VTextField v-model.number="settings.max_km" type="number" min="0.5" step="0.5" label="Maximum distance (km)" /></VCol>
              </template>
              <VCol v-else cols="12">
                <VTextarea
                  v-model="settings.areasText"
                  label="Areas: one per line, 'Area name | pincode, pincode | fee'"
                  rows="6"
                />
              </VCol>
            </VRow>
            <div class="d-flex gap-2 mt-4">
              <VBtn color="primary" @click="saveSettings">Save delivery settings</VBtn>
              <VBtn variant="tonal" href="/order" target="_blank">Open website</VBtn>
            </div>
            <p class="text-body-2 text-medium-emphasis mt-3">
              Distance is the straight-line distance from the branch times 1.3 for roads, so it is an estimate.
              The branch needs its latitude and longitude set for kilometre pricing.
            </p>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VDialog v-model="editOpen" max-width="560">
      <VCard>
        <VCardTitle>Edit driver</VCardTitle>
        <VCardText class="d-grid gap-3">
          <VTextField v-model="editForm.name" label="Name" />
          <VSelect v-model="editForm.gender" label="Gender" :items="genderItems" item-title="title" item-value="value" clearable />
          <VTextField v-model="editForm.phone" label="Phone" inputmode="tel" />
          <VSelect
            v-model="editForm.tier"
            label="Rider tier"
            :items="[{ title: 'Automatic (weekly + monthly targets decide)', value: 'auto' }, { title: 'Golden Rider Partner (pinned)', value: 'golden' }, { title: 'Silver Rider Partner (pinned)', value: 'silver' }]"
            item-title="title"
            item-value="value"
          />
          <VTextField v-model="editForm.pin" label="New 4-digit PIN (leave blank to keep)" maxlength="4" inputmode="numeric" />
        </VCardText>
        <VCardActions>
          <VBtn color="error" variant="text" @click="removeRider(editForm)">Delete</VBtn>
          <VSpacer />
          <VBtn variant="text" @click="editOpen = false">Cancel</VBtn>
          <VBtn color="primary" @click="saveEdit">Save</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="reviewOpen" max-width="560">
      <VCard v-if="reviewing">
        <VCardTitle>Review {{ reviewing.name }}</VCardTitle>
        <VCardText class="d-grid gap-3">
          <div>Phone: {{ reviewing.phone }}</div>
          <div class="text-body-2 text-medium-emphasis">Documents sent: {{ reviewing.submitted_at ? new Date(reviewing.submitted_at).toLocaleString() : 'not yet' }}</div>
          <div class="d-flex justify-space-between align-center">
            <span>Aadhaar: {{ reviewing.kyc?.aadhaar || 'not given' }}</span>
            <VBtn v-if="reviewing.kyc?.has_aadhaar_image" size="small" variant="tonal" @click="openDocument('aadhaar')">View photo</VBtn>
          </div>
          <div class="d-flex justify-space-between align-center">
            <span>PAN: {{ reviewing.kyc?.pan || 'not given' }}</span>
            <VBtn v-if="reviewing.kyc?.has_pan_image" size="small" variant="tonal" @click="openDocument('pan')">View photo</VBtn>
          </div>
          <div class="d-flex justify-space-between align-center">
            <span>Driving licence: {{ reviewing.kyc?.license || 'not given' }}</span>
            <VBtn v-if="reviewing.kyc?.has_license_image" size="small" variant="tonal" @click="openDocument('license')">View photo</VBtn>
          </div>
          <VTextarea v-model="rejectReason" label="Reason (shown to the driver if you reject)" rows="2" />
        </VCardText>
        <VCardActions>
          <VBtn color="error" variant="text" @click="removeRider(reviewing)">Delete driver</VBtn>
          <VBtn color="error" variant="tonal" @click="reject">Reject</VBtn>
          <VSpacer />
          <VBtn variant="text" @click="reviewOpen = false">Close</VBtn>
          <VBtn
            color="success"
            :disabled="!(reviewing.kyc?.has_aadhaar_image && reviewing.kyc?.has_pan_image && reviewing.kyc?.has_license_image)"
            @click="approve"
          >Approve</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
