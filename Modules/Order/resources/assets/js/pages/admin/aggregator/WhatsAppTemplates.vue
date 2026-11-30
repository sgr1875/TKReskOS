<script lang="ts" setup>
import WhatsAppMenuTheme from '@/modules/order/pages/admin/aggregator/WhatsAppMenuTheme.vue'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import {
  getWhatsAppTemplates,
  saveWhatsAppTemplates,
  type WhatsAppTemplate,
} from '@/modules/order/api/whatsappOrder.api.ts'

const loading = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const info = ref<string | null>(null)
const templates = ref<WhatsAppTemplate[]>([])
const original = ref<Record<string, string>>({})

// Sample values used only for the preview. The bot fills the real ones.
const samples: Record<string, string> = {
  lines: '1. Idli (2Pcs) - Rs 50\n2. Plain Dosa - Rs 70\n3. Filter Coffee - Rs 40',
  added: '2 x Idli (2Pcs)',
  problems: 'Item 99 is not on the menu.',
  total: '170',
  reference: 'ORD-EXAMPLE',
  reason: 'Kitchen is closed.',
  max: '30',
  payee: 'Seshan Govinda Rajan',
}

const dirty = computed(() => templates.value.some(t => t.body !== original.value[t.key]))

function preview(text: string) {
  return Object.entries(samples).reduce((out, [name, value]) => out.split(`{${name}}`).join(value), text)
}

async function load() {
  loading.value = true
  error.value = null
  try {
    const body = (await getWhatsAppTemplates()).data.body
    templates.value = body.templates
    original.value = Object.fromEntries(body.templates.map((t: WhatsAppTemplate) => [t.key, t.body]))
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not load the bot messages.'
  } finally {
    loading.value = false
  }
}

function resetOne(t: WhatsAppTemplate) {
  t.body = t.default
}

async function save() {
  saving.value = true
  error.value = null
  info.value = null
  try {
    // Only send what changed; an unchanged default is removed server-side, so sending all rows is also safe.
    const changed = templates.value
      .filter(t => t.body !== original.value[t.key])
      .map(t => ({ key: t.key, body: t.body }))
    await saveWhatsAppTemplates(changed.length ? changed : templates.value.map(t => ({ key: t.key, body: t.body })))
    info.value = 'Bot messages saved. New conversations use them straight away.'
    await load()
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not save the bot messages.'
  } finally {
    saving.value = false
  }
}

const themeRef = ref<InstanceType<typeof WhatsAppMenuTheme> | null>(null)

// Alt+S saves every section on this page that has changes.
function onAltS(event: KeyboardEvent) {
  if (!event.altKey || event.key.toLowerCase() !== 's' || event.ctrlKey || event.metaKey) {
    return
  }
  event.preventDefault()
  if (dirty.value) {
    save()
  }
  if (themeRef.value?.isDirty()) {
    themeRef.value.save()
  }
}

onMounted(() => {
  load()
  window.addEventListener('keydown', onAltS)
})
onBeforeUnmount(() => window.removeEventListener('keydown', onAltS))
</script>

<template>
  <div class="wa-tpl">
    <div class="wa-head">
      <div>
        <h1 class="wa-title">WhatsApp bot messages</h1>
        <p class="wa-hint">
          These are the replies the bot sends when a customer messages the restaurant. Edit the text and save.
          Use the placeholders shown under each message; leave a message empty to use the default text.
        </p>
      </div>
      <VBtn variant="tonal" color="success" prepend-icon="tabler-refresh" :loading="loading" @click="load">Reload</VBtn>
    </div>

    <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VAlert v-if="info" class="mb-4" closable type="success" variant="tonal" @click:close="info = null">{{ info }}</VAlert>

    <div class="wa-actions">
      <span class="wa-dirty">{{ dirty ? 'Unsaved changes' : 'All changes saved' }}</span>
      <VBtn color="success" variant="flat" :loading="saving" :disabled="!dirty" @click="save">Save messages (Alt+S)</VBtn>
    </div>

    <WhatsAppMenuTheme ref="themeRef" />

    <div v-for="t in templates" :key="t.key" class="wa-card">
      <div class="wa-card-head">
        <div>
          <div class="wa-label">{{ t.label }}</div>
          <div class="wa-placeholders">{{ t.hint }}</div>
        </div>
        <div class="wa-card-tools">
          <VChip v-if="t.body !== t.default" size="small" color="warning" variant="tonal">Edited</VChip>
          <VBtn size="small" variant="text" :disabled="t.body === t.default" @click="resetOne(t)">Reset to default</VBtn>
        </div>
      </div>

      <div class="wa-grid">
        <VTextarea
          v-model="t.body"
          label="Message text"
          rows="4"
          auto-grow
          variant="outlined"
          density="comfortable"
          counter="1000"
          maxlength="1000"
        />
        <div class="wa-preview">
          <div class="wa-preview-title">Preview (sample values)</div>
          <div class="wa-bubble">{{ preview(t.body) }}</div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.wa-tpl { --green: #0E7A3E; --saffron: #E8590C; --ink: #1B2A20; --muted: #5B6B60; color: var(--ink); }
.wa-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
.wa-title { margin: 0; font-size: 22px; font-weight: 700; color: #075429 !important; }
.wa-hint { margin: 4px 0 0; font-size: 13px; color: var(--muted); max-width: 720px; }
.wa-actions { display: flex; align-items: center; justify-content: flex-end; gap: 12px; margin-bottom: 12px; }
.wa-dirty { font-size: 12px; color: var(--muted); }
.wa-card { border: 1px solid #DCE9E0; border-top: 3px solid var(--green); border-radius: 14px; background: #fff; padding: 14px 16px; margin-bottom: 12px; }
.wa-card-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; margin-bottom: 8px; }
.wa-card-tools { display: flex; align-items: center; gap: 6px; }
.wa-label { font-weight: 700; color: #075429; }
.wa-placeholders { font-size: 12px; color: var(--muted); margin-top: 2px; }
.wa-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 16px; align-items: start; }
.wa-preview-title { font-size: 11px; text-transform: uppercase; letter-spacing: .5px; color: var(--muted); margin-bottom: 6px; }
.wa-bubble {
  white-space: pre-wrap;
  background: #DCF8C6;
  border-radius: 10px 10px 10px 2px;
  padding: 10px 12px;
  font-size: 14px;
  line-height: 1.45;
  box-shadow: 0 1px 1px rgba(0, 0, 0, .08);
  min-height: 80px;
}
@media (max-width: 900px) { .wa-grid { grid-template-columns: 1fr; } }
</style>
