<script lang="ts" setup>
import { useSetting } from '@/modules/setting/composables/setting'

interface KioskCategory { id: number, name: string, is_active: boolean, sequence: number | null }
interface KioskItem { id: number, name: string, is_active: boolean, category_id: number, category_name: string, sequence: number | null }

const { getSettings, update } = useSetting()
const categories = ref<KioskCategory[]>([])
const items = ref<KioskItem[]>([])
const loading = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const saved = ref(false)
const countryCode = ref('91')
const receiptTemplateId = ref<number | null>(null)
const receiptTemplates = ref<Array<{ id: number, name: string, paper_size: string }>>([])
const templateItems = computed(() => receiptTemplates.value.map(t => ({ id: t.id, label: `${t.name} (${t.paper_size})` })))

// Temporary close for kitchen or other issues. Reasons come from config/kiosk.php.
const tempClose = ref<{ active: boolean, reason: string | null }>({ active: false, reason: null })
const tempCloseReasons = ref<string[]>([])
// Urgent opening: the kiosk accepts orders outside opening hours and ignores the temporary close.
const emergencyOpen = ref(false)
// Frequent-customer award (kiosk): percentage voucher for customers identified by WhatsApp number.
const award = ref({ enabled: false, min_previous_visits: 2, mode: 'random', percent: 10, min_percent: 5, max_percent: 15, min_bill: 0 })
const awardModes = [
  { title: 'Random within a range', value: 'random' },
  { title: 'Fixed percentage', value: 'fixed' },
]

type DayKey = 'mon' | 'tue' | 'wed' | 'thu' | 'fri' | 'sat' | 'sun'
interface DayHours { closed: boolean, open: string, close: string }
const dayLabels: Record<DayKey, string> = { mon: 'Monday', tue: 'Tuesday', wed: 'Wednesday', thu: 'Thursday', fri: 'Friday', sat: 'Saturday', sun: 'Sunday' }
const hoursDays = Object.keys(dayLabels) as DayKey[]
// Without saved hours the kiosk stays open at all times. The form starts from 09:00-22:00 until hours are saved.
const hours = ref<Record<DayKey, DayHours>>(Object.fromEntries(hoursDays.map(d => [d, { closed: false, open: '09:00', close: '22:00' }])) as Record<DayKey, DayHours>)

function applySavedHours(saved: Partial<Record<DayKey, { closed?: boolean, open?: string | null, close?: string | null }>> | undefined) {
  if (!saved || !Object.keys(saved).length) return
  hoursDays.forEach((d) => {
    const row = saved[d] ?? {}
    hours.value[d] = { closed: Boolean(row.closed), open: row.open ?? '09:00', close: row.close ?? '22:00' }
  })
}

onMounted(async () => {
  loading.value = true
  try {
    const response = await getSettings('kiosk')
    if (response !== false && Array.isArray(response?.settings?.categories)) {
      categories.value = response.settings.categories.map((c: KioskCategory) => ({ ...c, sequence: c.sequence ?? null }))
      items.value = (response.settings.items ?? []).map((i: KioskItem) => ({ ...i, sequence: i.sequence ?? null }))
      countryCode.value = String(response.settings.whatsapp_country_code ?? '91')
      receiptTemplateId.value = response.settings.kiosk_receipt_template_id ?? null
      receiptTemplates.value = response.meta?.invoice_templates ?? []
      applySavedHours(response.settings.hours)
      tempClose.value = { active: Boolean(response.settings.temp_close?.active), reason: response.settings.temp_close?.reason || null }
      tempCloseReasons.value = response.settings.temp_close_reasons ?? []
      emergencyOpen.value = Boolean(response.settings.emergency_open)
      if (response.settings.frequent_award) award.value = { ...award.value, ...response.settings.frequent_award }
    } else if (response !== false) {
      error.value = 'Could not read the categories from the server.'
    } else {
      error.value = 'Could not load the categories.'
    }
  } catch {
    error.value = 'Could not load the categories.'
  } finally {
    loading.value = false
  }
})

// Items grouped under their category, in the same order as the category list.
const groupedItems = computed(() => categories.value
  .map(c => ({ category: c, list: items.value.filter(i => i.category_id === c.id) }))
  .filter(g => g.list.length))

async function save() {
  saving.value = true
  error.value = null
  try {
    // Blank or invalid sequence numbers go last, keeping their current relative order.
    const key = (c: KioskCategory, i: number) => (c.sequence && c.sequence > 0 ? c.sequence : 100000 + i)
    const sorted = categories.value
      .map((c, i) => ({ c, k: key(c, i), i }))
      .sort((a, b) => a.k - b.k || a.i - b.i)
      .map(x => x.c)
    categories.value = sorted.map((c, i) => ({ ...c, sequence: i + 1 }))

    // Products: sorted inside each category by their sequence (blank last), then numbered 1..n per category.
    // The saved list is every product in category order, so the kiosk shows the same sequence.
    const orderedItems: KioskItem[] = []
    for (const c of categories.value) {
      const group = items.value
        .map((it, i) => ({ it, i }))
        .filter(x => x.it.category_id === c.id)
        .sort((a, b) => {
          const ka = a.it.sequence && a.it.sequence > 0 ? a.it.sequence : 100000 + a.i
          const kb = b.it.sequence && b.it.sequence > 0 ? b.it.sequence : 100000 + b.i
          return ka - kb || a.i - b.i
        })
        .map(x => x.it)
      group.forEach((it, i) => { it.sequence = i + 1 })
      orderedItems.push(...group)
    }
    // Any product whose category is not listed keeps its place at the end.
    items.value.filter(i => !orderedItems.includes(i)).forEach(i => orderedItems.push(i))
    items.value = orderedItems
    await update('kiosk', {
      category_order: sorted.map(c => c.id),
      product_order: items.value.map(i => i.id),
      item_status: items.value.map(i => ({ id: i.id, is_active: i.is_active })),
      category_status: categories.value.map(c => ({ id: c.id, is_active: c.is_active })),
      whatsapp_country_code: countryCode.value.replace(/\D/g, '') || '91',
      hours: hours.value,
      temp_close: { active: tempClose.value.active, reason: tempClose.value.active ? tempClose.value.reason : null },
      emergency_open: emergencyOpen.value,
      frequent_award: { ...award.value },
      kiosk_receipt_template_id: receiptTemplateId.value,
    })
    saved.value = true
  } catch {
    error.value = 'Could not save the kiosk order.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardTitle>Receipt template</VCardTitle>
      <VCardText>
        <p class="mb-3 text-medium-emphasis">
          The invoice template printed for a kiosk order after payment. The kiosk shows a Print receipt button, and prints
          automatically when the order is paid. Empty uses the built-in receipt.
        </p>
        <VSelect
          v-model="receiptTemplateId"
          :items="templateItems"
          item-title="label"
          item-value="id"
          clearable
          label="Invoice template"
          max-width="420"
        >
        </VSelect>
      </VCardText>
    </VCard>

    <VCard class="mb-4">
      <VCardTitle>Frequent customer award</VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis mb-3">
          Customers who give their WhatsApp number at the kiosk get a single-use percentage voucher after they have paid for enough earlier visits.
          Without a coupon typed in, the award is applied automatically.
        </p>
        <VSwitch v-model="award.enabled" color="success" label="Frequent customer award is ON" hide-details class="mb-4" />
        <VRow>
          <VCol cols="12" md="4">
            <VTextField v-model.number="award.min_previous_visits" type="number" min="0" max="100" label="Earlier paid visits needed" hint="2 means the award starts on the 3rd visit" persistent-hint />
          </VCol>
          <VCol cols="12" md="4">
            <VSelect v-model="award.mode" :items="awardModes" item-title="title" item-value="value" label="Percentage" />
          </VCol>
          <VCol cols="12" md="4">
            <VTextField v-model.number="award.min_bill" type="number" min="0" label="Minimum bill" prefix="₹" />
          </VCol>
          <VCol v-if="award.mode === 'fixed'" cols="12" md="4">
            <VTextField v-model.number="award.percent" type="number" min="0" max="100" step="0.5" label="Fixed percent" suffix="%" />
          </VCol>
          <template v-else>
            <VCol cols="12" md="4">
              <VTextField v-model.number="award.min_percent" type="number" min="0" max="100" step="0.5" label="Lowest percent" suffix="%" />
            </VCol>
            <VCol cols="12" md="4">
              <VTextField v-model.number="award.max_percent" type="number" min="0" max="100" step="0.5" label="Highest percent" suffix="%" />
            </VCol>
          </template>
        </VRow>
      </VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn color="primary" :loading="saving" :disabled="loading" @click="save">Save</VBtn>
      </VCardActions>
    </VCard>
    <VCard class="mb-4">
      <VCardTitle>Urgent opening</VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis mb-3">
          Turn on for an urgent or unplanned opening. The kiosk then accepts orders at any time, ignoring the opening hours and the temporary close.
          Turn it off again when the emergency is over.
        </p>
        <VSwitch v-model="emergencyOpen" color="success" label="Urgent opening is ON" hide-details class="mb-3" />
      </VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn color="primary" accesskey="s" :loading="saving" :disabled="loading" @click="save">Save</VBtn>
      </VCardActions>
    </VCard>

    <VCard class="mb-4">
      <VCardTitle>Temporary close</VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis mb-3">
          Close the kiosk for a kitchen or other issue. Customers see the reason and "Kiosk will resume soon", and it refuses orders until you switch it back on.
          It is not affected by opening hours.
        </p>
        <VSwitch v-model="tempClose.active" color="error" label="Kiosk temporarily closed" hide-details class="mb-3" />
        <VSelect
          v-model="tempClose.reason"
          :items="tempCloseReasons"
          label="Reason"
          :disabled="!tempClose.active"
          :rules="tempClose.active ? [(v: string) => !!v || 'Choose a reason'] : []"
          style="max-width: 360px"
        />
      </VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn color="primary" :loading="saving" :disabled="loading" @click="save">Save</VBtn>
      </VCardActions>
    </VCard>

    <VCard class="mb-4">
      <VCardTitle>Kiosk opening hours</VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis mb-3">
          The kiosk is closed outside these hours and shows a countdown to the next opening. Tick Closed for a day the kiosk does not open.
          A closing time earlier than the opening time means the day runs past midnight.
        </p>
        <div
          v-for="d in hoursDays"
          :key="d"
          class="d-flex align-center ga-3 mb-2 flex-wrap"
        >
          <div style="width: 110px">{{ dayLabels[d] }}</div>
          <VCheckbox v-model="hours[d].closed" label="Closed" hide-details density="compact" />
          <VTextField v-model="hours[d].open" type="time" label="Opens" density="compact" hide-details :disabled="hours[d].closed" style="max-width: 160px" />
          <VTextField v-model="hours[d].close" type="time" label="Closes" density="compact" hide-details :disabled="hours[d].closed" style="max-width: 160px" />
        </div>
      </VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn color="primary" :loading="saving" :disabled="loading" @click="save">Save hours</VBtn>
      </VCardActions>
    </VCard>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VAlert v-if="saved" class="mb-4" closable type="success" variant="tonal" @click:close="saved = false">Kiosk order saved.</VAlert>

    <VCard class="mb-4">
      <VCardTitle>WhatsApp takeaway alert</VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis mb-4">
          Country code added in front of the 10-digit mobile number that customers type at the kiosk.
        </p>
        <VTextField
          v-model="countryCode"
          label="Country code"
          prefix="+"
          placeholder="91"
          maxlength="4"
          inputmode="numeric"
          density="compact"
          style="max-width: 220px"
          :rules="[v => /^\d{1,4}$/.test(String(v).trim()) || 'Digits only, up to 4']"
        />
      </VCardText>
    </VCard>

    <VCard class="mb-4">
      <VCardTitle>Kiosk menu order</VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis mb-2">
          Type a sequence number next to each category (1 is shown first), then save. Categories with no number go last.
          Categories that are switched off in the menu stay hidden on the kiosk.
        </p>
      </VCardText>
    </VCard>

    <VCard>
      <VList v-if="categories.length" lines="one">
        <template v-for="(category, index) in categories" :key="category.id">
          <VListItem>
            <VListItemTitle>{{ category.name }}</VListItemTitle>
            <template #append>
              <VChip v-if="!category.is_active" size="small" variant="tonal" class="me-4">hidden</VChip>
              <VSwitch
                v-model="category.is_active"
                color="primary"
                density="compact"
                hide-details
                inset
                class="me-4"
                :label="category.is_active ? 'On' : 'Off'"
              />
              <VTextField
                v-model.number="category.sequence"
                type="number"
                min="1"
                label="Sequence"
                density="compact"
                variant="outlined"
                hide-details
                style="max-inline-size: 120px"
              />
            </template>
          </VListItem>
          <VDivider v-if="index < categories.length - 1" />
        </template>
      </VList>
      <VCardText v-else-if="!loading">No categories yet.</VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn color="primary" :loading="saving" :disabled="loading || !categories.length" @click="save">Save order</VBtn>
      </VCardActions>
    </VCard>
    <VCard class="mt-4">
      <VCardTitle>Items on / off</VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis mb-2">
          Switch an item off to hide it from the kiosk and the POS. Saving applies it to both.
          Type a sequence number next to each item to set the order inside its category on the kiosk (1 is shown first). Items with no number go last.
        </p>
      </VCardText>
      <template v-for="group in groupedItems" :key="group.category.id">
        <VDivider />
        <VCardSubtitle class="pt-3">{{ group.category.name }}</VCardSubtitle>
        <VList lines="one">
          <VListItem v-for="item in group.list" :key="item.id">
            <VListItemTitle :class="{ 'text-disabled': !item.is_active }">{{ item.name }}</VListItemTitle>
            <template #append>
              <VTextField
                v-model.number="item.sequence"
                type="number"
                min="1"
                label="Sequence"
                density="compact"
                variant="outlined"
                hide-details
                style="max-inline-size: 120px"
                class="me-4"
              />
              <VSwitch v-model="item.is_active" color="primary" density="compact" hide-details inset :label="item.is_active ? 'On' : 'Off'" />
            </template>
          </VListItem>
        </VList>
      </template>
      <VCardActions>
        <VSpacer />
        <VBtn color="primary" :loading="saving" :disabled="loading || !items.length" @click="save">Save items</VBtn>
      </VCardActions>
    </VCard>
  </div>
</template>
