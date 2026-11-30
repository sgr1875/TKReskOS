<script lang="ts" setup>
import { computed, onMounted, ref } from 'vue'
import { getWhatsAppMenuTheme, saveWhatsAppMenuTheme } from '@/modules/order/api/whatsappOrder.api.ts'

const loading = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const info = ref<string | null>(null)
const colours = ref<Record<string, string>>({})
const defaults = ref<Record<string, string>>({})
const labels = ref<Record<string, string>>({})
const original = ref<Record<string, string>>({})

const keys = computed(() => Object.keys(labels.value))
const dirty = computed(() => keys.value.some(k => colours.value[k] !== original.value[k]))
const HEX = /^#[0-9A-Fa-f]{6}$/

async function load() {
  loading.value = true
  error.value = null
  try {
    const body = (await getWhatsAppMenuTheme()).data.body
    colours.value = { ...body.colours }
    defaults.value = body.defaults
    labels.value = body.labels
    original.value = { ...body.colours }
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not load the menu card colours.'
  } finally {
    loading.value = false
  }
}

function resetAll() {
  colours.value = { ...defaults.value }
}

async function save() {
  if (!dirty.value || saving.value) {
    return
  }
  const invalid = keys.value.find(k => !HEX.test(colours.value[k] ?? ''))
  if (invalid) {
    error.value = `${labels.value[invalid]} must be a colour like #0E7A3E.`
    return
  }
  saving.value = true
  error.value = null
  info.value = null
  try {
    await saveWhatsAppMenuTheme(colours.value)
    info.value = 'Menu card colours saved. The next menu card uses them.'
    await load()
  } catch (e: any) {
    error.value = e?.response?.data?.errors?.colours?.join(' ') || e?.response?.data?.message || 'Could not save the menu card colours.'
  } finally {
    saving.value = false
  }
}

onMounted(load)

defineExpose({ save, isDirty: () => dirty.value })
</script>

<template>
  <div class="wa-theme">
    <div class="wa-theme-head">
      <div>
        <div class="wa-label">Menu card colours</div>
        <div class="wa-placeholders">Colours of the menu picture the bot sends. Pick a colour or type a hex code.</div>
      </div>
      <div class="wa-theme-tools">
        <VBtn size="small" variant="text" :disabled="saving" @click="resetAll">Reset to default</VBtn>
        <VBtn size="small" color="success" variant="flat" :loading="saving" :disabled="!dirty" @click="save">Save colours (Alt+S)</VBtn>
      </div>
    </div>

    <VAlert v-if="error" class="mb-3" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>
    <VAlert v-if="info" class="mb-3" closable type="success" variant="tonal" @click:close="info = null">{{ info }}</VAlert>

    <div class="wa-preview-strip" :style="{ background: colours.header }">
      <span class="wa-preview-title" :style="{ color: colours.title }">Main Branch</span>
      <span class="wa-preview-sub" :style="{ color: colours.subtitle }">Menu - reply with the numbers</span>
      <div class="wa-preview-accent" :style="{ background: colours.accent }" />
      <div class="wa-preview-row" :style="{ background: colours.zebra }">
        <span class="wa-preview-badge" :style="{ background: colours.accent, color: colours.badge_text }">1</span>
        <span class="wa-preview-name" :style="{ color: colours.ink }">Idli (2 Pcs)</span>
        <span class="wa-preview-price" :style="{ color: colours.price }">Rs 50</span>
      </div>
      <div class="wa-preview-foot" :style="{ color: colours.muted, borderTopColor: colours.divider }">Reply "confirm" when your order is ready.</div>
    </div>

    <div class="wa-theme-grid">
      <div v-for="k in keys" :key="k" class="wa-theme-field">
        <div class="wa-theme-field-label">{{ labels[k] }}</div>
        <div class="wa-theme-field-input">
          <input
            v-model="colours[k]"
            type="color"
            class="wa-swatch"
            :aria-label="labels[k]"
            :value="colours[k]"
          />
          <VTextField
            v-model="colours[k]"
            density="compact"
            variant="outlined"
            hide-details
            maxlength="7"
            :error="!HEX.test(colours[k] ?? '')"
          />
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.wa-theme { border: 1px solid #DCE9E0; border-top: 3px solid #0E7A3E; border-radius: 14px; background: #fff; padding: 14px 16px; margin-bottom: 14px; }
.wa-theme-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; margin-bottom: 10px; }
.wa-theme-tools { display: flex; align-items: center; gap: 6px; }
.wa-label { font-weight: 700; color: #075429; }
.wa-placeholders { font-size: 12px; color: #5B6B60; margin-top: 2px; }
.wa-preview-strip { border-radius: 12px; overflow: hidden; margin-bottom: 14px; max-width: 420px; }
.wa-preview-title { display: block; padding: 12px 14px 0; font-weight: 700; font-size: 18px; }
.wa-preview-sub { display: block; padding: 2px 14px 12px; font-size: 12px; }
.wa-preview-accent { height: 4px; }
.wa-preview-row { display: flex; align-items: center; gap: 10px; padding: 10px 14px; }
.wa-preview-badge { width: 24px; height: 24px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; }
.wa-preview-name { flex: 1; font-size: 14px; }
.wa-preview-price { font-weight: 700; font-size: 14px; }
.wa-preview-foot { padding: 8px 14px 12px; font-size: 11px; border-top: 1px solid; background: #fff; }
.wa-theme-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 12px; }
.wa-theme-field-label { font-size: 12px; color: #5B6B60; margin-bottom: 4px; }
.wa-theme-field-input { display: flex; align-items: center; gap: 8px; }
.wa-swatch { width: 40px; height: 40px; padding: 0; border: 1px solid #DCE9E0; border-radius: 8px; background: none; cursor: pointer; flex-shrink: 0; }
</style>
