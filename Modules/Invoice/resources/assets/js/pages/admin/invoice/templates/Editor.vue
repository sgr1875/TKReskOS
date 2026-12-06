<script lang="ts" setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import {
  previewTemplate,
  setDefaultTemplate,
  showTemplate,
  updateTemplate,
} from '@/modules/invoice/api/invoice-template.api.ts'
import type { InvoicePaperSize, InvoiceTemplateBlock } from '@/modules/invoice/api/invoice-template.api.ts'

// Page size and limits mirror Modules/Invoice/app/Support/InvoiceTemplateLayout.php.
const PAGE_W = 210
const PAGE_H = 297
const SCALE = 2.6 // screen pixels per millimetre
const MIN_SIZE = 5
const MIN_FONT = 0.6
const MAX_FONT = 1.8

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const toast = useToast()

const loading = ref(true)
const notFound = ref(false)
const saving = ref(false)
const name = ref('')
const isDefault = ref(false)
const paper = ref<InvoicePaperSize>('A4')
const isThermal = computed(() => paper.value !== 'A4')
const blocks = ref<InvoiceTemplateBlock[]>([])
const defaultBlocks = ref<InvoiceTemplateBlock[]>([])
const selectedKey = ref<string | null>(null)
const previewUrl = ref<string | null>(null)
const previewOpen = ref(false)
const savedSnapshot = ref('')

const templateId = computed(() => (route.params as Record<string, any>).id)
const snapshot = () => JSON.stringify({ name: name.value, blocks: blocks.value })
const dirty = computed(() => savedSnapshot.value !== '' && snapshot() !== savedSnapshot.value)
const selected = computed(() => blocks.value.find((b) => b.key === selectedKey.value) ?? null)

const clamp = (value: number, min: number, max: number) => Math.min(max, Math.max(min, value))
const snap = (value: number) => Math.round(value * 2) / 2

const label = (key: string) => t(`invoice::invoices.templates.blocks.${key}`)

const isCustom = (key: string) => key.startsWith('custom_')
const MAX_CUSTOM = 8
const customCount = computed(() => blocks.value.filter((b) => isCustom(b.key)).length)
const canAddBlock = computed(() => customCount.value < MAX_CUSTOM)

// Name shown for a block on the page, in the panel and in the roll list.
const blockLabel = (block: InvoiceTemplateBlock) => {
  if (!isCustom(block.key)) return label(block.key)
  const title = (block.title ?? '').trim()
  return title !== '' ? title : t('invoice::invoices.templates.text_block')
}

// Sample text on the A4 canvas. A custom block shows its own body once it has text.
const sampleText = (block: InvoiceTemplateBlock) => {
  if (isCustom(block.key)) return (block.body ?? '').trim() !== '' ? block.body : t('invoice::invoices.templates.block_body')
  return sample[block.key]
}

function addBlock() {
  if (!canAddBlock.value) return
  const used = new Set(blocks.value.map((b) => b.key))
  const key = Array.from({ length: MAX_CUSTOM }, (_, i) => `custom_${i + 1}`).find((k) => !used.has(k))
  if (!key) return
  const block: InvoiceTemplateBlock = isThermal.value
    ? { key, visible: true, font: 1, title: '', body: '' }
    : { key, visible: true, x: 12, y: 240, w: 90, h: 30, font: 1, title: '', body: '' }
  blocks.value = [...blocks.value, block]
  selectedKey.value = key
}

function removeBlock(key: string) {
  blocks.value = blocks.value.filter((b) => b.key !== key)
  if (selectedKey.value === key) selectedKey.value = null
}

const sample: Record<string, string> = {
  logo: 'LOGO',
  brand: 'Business name',
  title: 'INVOICE',
  meta: 'Invoice no · Date · Branch',
  seller: 'Seller name\nAddress, city, country',
  buyer: 'Billing address\nPhone, email',
  qr: 'QR',
  items: '1  Item description      ₹ 47.62\n2  Item description      ₹ 76.19\n3  Item description      ₹ 20.00',
  payment: 'Payment summary',
  totals: 'Sub total\nTax\nTotal',
  footer: 'Document ID',
}

const blockStyle = (b: InvoiceTemplateBlock) => ({
  left: `${b.x * SCALE}px`,
  top: `${b.y * SCALE}px`,
  width: `${b.w * SCALE}px`,
  height: `${b.h * SCALE}px`,
})

const pageStyle = { width: `${PAGE_W * SCALE}px`, height: `${PAGE_H * SCALE}px` }

// Thermal roll preview. 1 mm is 3.78 CSS px (96 dpi), so the roll is drawn at its real printed width.
const MM_PX = 3.78
const rollWidthMm = computed(() => (paper.value === '58mm' ? 58 : 80))
const rollStyle = computed(() => ({ width: `${(rollWidthMm.value - 8) * MM_PX}px` }))
// Same base sizes as the server render (8pt on 58mm, 9pt on 80mm), converted pt to px.
const rollBlockStyle = (b: InvoiceTemplateBlock) => ({
  fontSize: `${((rollWidthMm.value <= 58 ? 8 : 9) * b.font * 1.333).toFixed(1)}px`,
})
const dragFrom = ref<number | null>(null)
function reorderTo(to: number) {
  const from = dragFrom.value
  dragFrom.value = null
  if (from === null || from === to) return
  const next = [...blocks.value]
  const [moved] = next.splice(from, 1)
  next.splice(to, 0, moved)
  blocks.value = next
}

const errorMessage = (e: any): string => e?.response?.data?.message ?? t('core::errors.an_unexpected_error_occurred')

async function load() {
  loading.value = true
  try {
    const body = (await showTemplate(templateId.value)).data.body
    name.value = body.name
    paper.value = body.paper_size
    isDefault.value = body.is_default
    blocks.value = body.layout.blocks
    defaultBlocks.value = body.default_layout.blocks
    savedSnapshot.value = snapshot()
  } catch (e: any) {
    if (e?.response?.status === 404) {
      notFound.value = true
    } else {
      toast.error(errorMessage(e))
    }
  } finally {
    loading.value = false
  }
}

async function save(): Promise<boolean> {
  if (!name.value.trim()) {
    toast.error(t('invoice::invoices.templates.name_required'))
    return false
  }
  saving.value = true
  try {
    const body = (await updateTemplate(templateId.value, {
      name: name.value.trim(),
      paper_size: paper.value,
      layout: { blocks: blocks.value },
    })).data.body
    name.value = body.name
    blocks.value = body.layout.blocks
    savedSnapshot.value = snapshot()
    toast.success(t('invoice::invoices.templates.saved'))
    return true
  } catch (e) {
    toast.error(errorMessage(e))
    return false
  } finally {
    saving.value = false
  }
}

async function makeDefault() {
  try {
    await setDefaultTemplate(templateId.value)
    isDefault.value = true
  } catch (e) {
    toast.error(errorMessage(e))
  }
}

async function preview() {
  // Preview opens in a dialog on this page, so no new tab or popup is needed.
  if (dirty.value && !(await save())) return
  try {
    const response = await previewTemplate(templateId.value)
    closePreview()
    previewUrl.value = URL.createObjectURL(new Blob([response.data], { type: 'application/pdf' }))
    previewOpen.value = true
  } catch (e: any) {
    let message = t('core::errors.an_unexpected_error_occurred')
    try {
      message = JSON.parse(await e.response.data.text()).message ?? message
    } catch {
      // Keep the generic message when the body is not JSON.
    }
    toast.error(message)
  }
}

function closePreview() {
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
  previewUrl.value = null
  previewOpen.value = false
}

function openPreviewInTab() {
  if (previewUrl.value) window.open(previewUrl.value, '_blank')
}

function downloadPreview() {
  if (!previewUrl.value) return
  const link = document.createElement('a')
  link.href = previewUrl.value
  link.download = `${name.value.trim() || 'invoice-template'}.pdf`
  link.click()
}

function selectBlock(key: string) {
  selectedKey.value = key
  nextTick(() => document.getElementById(`row-${key}`)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }))
}

// Clicking a custom block's text on the roll (or its panel) puts the cursor in the matching textbox or textarea.
function focusField(key: string, field: 'title' | 'body') {
  selectBlock(key)
  nextTick(() => {
    const el = document.getElementById(`blk-${field}-${key}`) as HTMLInputElement | HTMLTextAreaElement | null
    el?.scrollIntoView({ block: 'center', behavior: 'smooth' })
    el?.focus()
  })
}

function resetLayout() {
  blocks.value = JSON.parse(JSON.stringify(defaultBlocks.value))
  selectedKey.value = null
}

function goBack() {
  if (dirty.value && !window.confirm(t('invoice::invoices.templates.unsaved'))) return
  router.push({ name: 'admin.invoices.templates.index', query: { paper: paper.value } })
}

// Dragging: move keeps the block inside the page; resize keeps its top-left corner fixed.
type Drag = {
  mode: 'move' | 'resize'
  key: string
  startX: number
  startY: number
  origin: { x: number; y: number; w: number; h: number }
}
let drag: Drag | null = null

function startDrag(event: PointerEvent, block: InvoiceTemplateBlock, mode: 'move' | 'resize') {
  event.preventDefault()
  event.stopPropagation()
  selectedKey.value = block.key
  drag = {
    mode,
    key: block.key,
    startX: event.clientX,
    startY: event.clientY,
    origin: { x: block.x, y: block.y, w: block.w, h: block.h },
  }
  window.addEventListener('pointermove', onPointerMove)
  window.addEventListener('pointerup', onPointerUp)
}

function onPointerMove(event: PointerEvent) {
  if (!drag) return
  const block = blocks.value.find((b) => b.key === drag!.key)
  if (!block) return
  const dx = (event.clientX - drag.startX) / SCALE
  const dy = (event.clientY - drag.startY) / SCALE
  const o = drag.origin
  if (drag.mode === 'move') {
    block.x = snap(clamp(o.x + dx, 0, PAGE_W - block.w))
    block.y = snap(clamp(o.y + dy, 0, PAGE_H - block.h))
  } else {
    block.w = snap(clamp(o.w + dx, MIN_SIZE, PAGE_W - block.x))
    block.h = snap(clamp(o.h + dy, MIN_SIZE, PAGE_H - block.y))
  }
}

function onPointerUp() {
  drag = null
  window.removeEventListener('pointermove', onPointerMove)
  window.removeEventListener('pointerup', onPointerUp)
}

// Arrow keys nudge the selected block: 1 mm, or 5 mm with Shift.
function onKeydown(event: KeyboardEvent) {
  if (isThermal.value) return
  const target = event.target as HTMLElement | null
  if (target && (['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName) || target.isContentEditable)) return
  const block = selected.value
  if (!block) return
  const step = event.shiftKey ? 5 : 1
  const nudge: Record<string, [number, number]> = {
    ArrowLeft: [-step, 0],
    ArrowRight: [step, 0],
    ArrowUp: [0, -step],
    ArrowDown: [0, step],
  }
  const delta = nudge[event.key]
  if (!delta) return
  event.preventDefault()
  block.x = clamp(block.x + delta[0], 0, PAGE_W - block.w)
  block.y = clamp(block.y + delta[1], 0, PAGE_H - block.h)
}

// Numeric fields: clamp to the page so the saved layout always fits.
function setField(field: 'x' | 'y' | 'w' | 'h', value: string | number) {
  const block = selected.value
  const number = Number(value)
  if (!block || Number.isNaN(number)) return
  if (field === 'x') block.x = clamp(number, 0, PAGE_W - block.w)
  if (field === 'y') block.y = clamp(number, 0, PAGE_H - block.h)
  if (field === 'w') block.w = clamp(number, MIN_SIZE, PAGE_W - block.x)
  if (field === 'h') block.h = clamp(number, MIN_SIZE, PAGE_H - block.y)
}

// Thermal rolls stack blocks: the array order is the print order.
function moveBlock(index: number, direction: -1 | 1) {
  const target = index + direction
  if (target < 0 || target >= blocks.value.length) return
  const list = [...blocks.value]
  ;[list[index], list[target]] = [list[target], list[index]]
  blocks.value = list
}

onMounted(() => {
  load()
  window.addEventListener('keydown', onKeydown)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKeydown)
  onPointerUp()
})
</script>

<template>
  <PageStateWrapper
    :loading="loading"
    :not-found="notFound"
  >
    <VContainer
      v-if="!notFound"
      fluid
    >
      <VRow justify="center">
        <VCol
          cols="12"
          xl="11"
        >
          <VCard class="pa-5">
            <div class="d-flex align-center flex-wrap ga-3 mb-3">
              <VBtn
                variant="text"
                prepend-icon="tabler-arrow-left"
                @click="goBack"
              >
                {{ t('invoice::invoices.templates.back') }}
              </VBtn>
              <VTextField
                v-model="name"
                :label="t('invoice::invoices.templates.name')"
                maxlength="120"
                density="compact"
                hide-details
                style="max-width: 320px"
              />
              <VChip
                size="small"
                variant="tonal"
                label
              >
                {{ t(`invoice::invoices.templates.paper_sizes.${paper}`) }}
              </VChip>
              <VChip
                v-if="isDefault"
                color="success"
                size="small"
                label
              >
                {{ t('invoice::invoices.templates.default') }}
              </VChip>
              <VSpacer />
              <VBtn
                v-if="!isDefault"
                variant="outlined"
                prepend-icon="tabler-star"
                @click="makeDefault"
              >
                {{ t('invoice::invoices.templates.set_default') }}
              </VBtn>
              <VBtn
                variant="outlined"
                prepend-icon="tabler-refresh"
                @click="resetLayout"
              >
                {{ t('invoice::invoices.templates.reset') }}
              </VBtn>
              <VBtn
                variant="outlined"
                prepend-icon="tabler-text-plus"
                :disabled="!canAddBlock"
                @click="addBlock"
              >
                {{ t('invoice::invoices.templates.add_block') }}
              </VBtn>
              <VBtn
                variant="outlined"
                prepend-icon="tabler-eye"
                @click="preview"
              >
                {{ t('invoice::invoices.templates.preview') }}
              </VBtn>
              <VBtn
                color="primary"
                :loading="saving"
                prepend-icon="tabler-device-floppy"
                @click="save"
              >
                {{ t('invoice::invoices.templates.save') }}
              </VBtn>
            </div>

            <p
              v-if="!isThermal"
              class="text-body-2 text-medium-emphasis mb-4"
            >
              {{ t('invoice::invoices.templates.hint') }}
            </p>

            <div
              v-if="!isThermal"
              class="editor"
            >
              <div class="canvas-wrap">
                <div
                  class="page-canvas"
                  :style="pageStyle"
                  @pointerdown.self="selectedKey = null"
                >
                  <div
                    v-for="block in blocks"
                    :key="block.key"
                    class="pg-block"
                    :class="{
                      'is-hidden': !block.visible,
                      'is-selected': block.key === selectedKey,
                    }"
                    :style="blockStyle(block)"
                    @pointerdown="startDrag($event, block, 'move')"
                  >
                    <span class="pg-label">{{ blockLabel(block) }}</span>
                    <div
                      class="pg-sample"
                      :style="{ fontSize: `${(block.font * 7).toFixed(1)}px` }"
                    >
                      {{ sampleText(block) }}
                    </div>
                    <span
                      v-if="block.key === selectedKey"
                      class="pg-handle"
                      @pointerdown="startDrag($event, block, 'resize')"
                    />
                  </div>
                </div>
              </div>

              <aside class="panel">
                <div class="panel-label">
                  {{ t('invoice::invoices.templates.blocks_title') }}
                </div>
                <div
                  v-for="block in blocks"
                  :key="`toggle-${block.key}`"
                  class="block-toggle" :id="`row-${block.key}`"
                  :class="{ 'is-selected': block.key === selectedKey }"
                  @click="selectBlock(block.key)"
                >
                  <VCheckbox
                    v-model="block.visible"
                    :label="blockLabel(block)"
                    density="compact"
                    hide-details
                    @click.stop
                  />
                </div>
                <VDivider class="my-3" />
                <template v-if="selected">
                  <div class="panel-title">
                    {{ blockLabel(selected) }}
                  </div>
                  <VCheckbox
                    v-model="selected.visible"
                    :label="t('invoice::invoices.templates.visible')"
                    density="compact"
                    hide-details
                  />
                  <div class="panel-label">
                    {{ t('invoice::invoices.templates.font_size') }}: {{ Math.round(selected.font * 100) }}%
                  </div>
                  <VSlider
                    v-model="selected.font"
                    :min="MIN_FONT"
                    :max="MAX_FONT"
                    :step="0.05"
                    color="warning"
                    hide-details
                  />
                  <div class="panel-label">
                    {{ t('invoice::invoices.templates.position') }}
                  </div>
                  <div class="pos-grid">
                    <VTextField
                      :label="t('invoice::invoices.templates.x')"
                      :model-value="selected.x"
                      type="number"
                      step="0.5"
                      density="compact"
                      hide-details
                      @update:model-value="setField('x', $event)"
                    />
                    <VTextField
                      :label="t('invoice::invoices.templates.y')"
                      :model-value="selected.y"
                      type="number"
                      step="0.5"
                      density="compact"
                      hide-details
                      @update:model-value="setField('y', $event)"
                    />
                    <VTextField
                      :label="t('invoice::invoices.templates.w')"
                      :model-value="selected.w"
                      type="number"
                      step="0.5"
                      density="compact"
                      hide-details
                      @update:model-value="setField('w', $event)"
                    />
                    <VTextField
                      :label="t('invoice::invoices.templates.h')"
                      :model-value="selected.h"
                      type="number"
                      step="0.5"
                      density="compact"
                      hide-details
                      @update:model-value="setField('h', $event)"
                    />
                  </div>
                  <template v-if="isCustom(selected.key)">
                    <VTextField
                      :id="`blk-title-${selected.key}`"
                      v-model="selected.title"
                      :label="t('invoice::invoices.templates.block_title')"
                      maxlength="80"
                      density="compact"
                      class="mt-3"
                      hide-details
                    />
                    <VTextarea
                      :id="`blk-body-${selected.key}`"
                      v-model="selected.body"
                      :label="t('invoice::invoices.templates.block_body')"
                      maxlength="2000"
                      rows="5"
                      auto-grow
                      density="compact"
                      class="mt-3"
                      hide-details
                    />
                    <VBtn
                      variant="text"
                      color="error"
                      prepend-icon="tabler-trash"
                      class="mt-3"
                      @click="removeBlock(selected.key)"
                    >
                      {{ t('invoice::invoices.templates.delete_block') }}
                    </VBtn>
                  </template>
                </template>
                <p
                  v-else
                  class="text-medium-emphasis"
                >
                  {{ t('invoice::invoices.templates.none_selected') }}
                </p>

                <p class="panel-note text-medium-emphasis">
                  {{ t('invoice::invoices.templates.custom_note') }}
                </p>
                <p class="panel-note text-medium-emphasis">
                  {{ t('invoice::invoices.templates.items_note') }}
                </p>
              </aside>
            </div>
            <div
              v-else
              class="thermal-editor"
            >
              <div class="roll-wrap">
                <div class="roll-caption text-medium-emphasis">
                  {{ t('invoice::invoices.templates.roll_preview') }} · {{ rollWidthMm }} mm
                </div>
                <div
                  class="roll"
                  :style="rollStyle"
                  @click="selectedKey = null"
                >
                  <div
                    v-for="(block, index) in blocks"
                    :key="block.key"
                    class="roll-block"
                    :class="{
                      'is-hidden': !block.visible,
                      'is-selected': block.key === selectedKey,
                      'is-drop': dragFrom !== null && dragFrom !== index,
                    }"
                    :style="rollBlockStyle(block)"
                    draggable="true"
                    @click.stop="selectBlock(block.key)"
                    @dragstart="dragFrom = index"
                    @dragover.prevent
                    @drop.prevent="reorderTo(index)"
                    @dragend="dragFrom = null"
                  >
                    <div
                      v-if="block.key === selectedKey"
                      class="roll-tools"
                    >
                      <button
                        type="button"
                        :disabled="index === 0"
                        @click.stop="moveBlock(index, -1)"
                      >
                        <VIcon
                          icon="tabler-arrow-up"
                          size="14"
                        />
                      </button>
                      <button
                        type="button"
                        :disabled="index === blocks.length - 1"
                        @click.stop="moveBlock(index, 1)"
                      >
                        <VIcon
                          icon="tabler-arrow-down"
                          size="14"
                        />
                      </button>
                      <button
                        type="button"
                        @click.stop="block.visible = !block.visible"
                      >
                        <VIcon
                          :icon="block.visible ? 'tabler-eye' : 'tabler-eye-off'"
                          size="14"
                        />
                      </button>
                    </div>

                    <div
                      v-if="block.key === 'logo'"
                      class="roll-logo"
                    >
                      LOGO
                    </div>
                    <div
                      v-else-if="block.key === 'brand'"
                      class="roll-center roll-bold"
                    >
                      {{ sample.brand }}
                    </div>
                    <div
                      v-else-if="block.key === 'title'"
                      class="roll-center roll-bold"
                    >
                      INVOICE
                    </div>
                    <div
                      v-else-if="block.key === 'meta'"
                      class="roll-center"
                    >
                      #INV-15-00050 · 02 Dec 2026
                    </div>
                    <div
                      v-else-if="block.key === 'seller' || block.key === 'buyer'"
                    >
                      <div class="roll-bold">{{ block.key === 'seller' ? 'Seller name' : 'Billing address' }}</div>
                      <div>Address, city, country</div>
                      <div>VAT / GSTIN: 00AAAAA0000A1Z5</div>
                    </div>
                    <div
                      v-else-if="block.key === 'items'"
                    >
                      <div class="roll-row roll-bold">
                        <span>Description</span><span>Amount</span>
                      </div>
                      <div class="roll-row">
                        <span>1 × Item description</span><span>47.62</span>
                      </div>
                      <div class="roll-row">
                        <span>2 × Item description</span><span>76.19</span>
                      </div>
                    </div>
                    <div
                      v-else-if="block.key === 'totals'"
                    >
                      <div class="roll-row">
                        <span>Sub total</span><span>95.24</span>
                      </div>
                      <div class="roll-row">
                        <span>CGST 2.5%</span><span>2.38</span>
                      </div>
                      <div class="roll-row">
                        <span>SGST 2.5%</span><span>2.38</span>
                      </div>
                      <div class="roll-row roll-bold">
                        <span>Total</span><span>100.00</span>
                      </div>
                    </div>
                    <div
                      v-else-if="block.key === 'payment'"
                    >
                      <div class="roll-bold">Payment summary</div>
                      <div class="roll-row">
                        <span>Cash</span><span>100.00</span>
                      </div>
                    </div>
                    <div
                      v-else-if="block.key === 'qr'"
                      class="roll-qr"
                    >
                      QR
                    </div>
                    <div
                      v-else-if="block.key === 'footer'"
                      class="roll-center roll-small"
                    >
                      Thank you for your visit
                    </div>
                    <template v-else-if="isCustom(block.key)">
                      <div
                        v-if="(block.title ?? '').trim() !== ''"
                        class="roll-bold roll-editable"
                        @click.stop="focusField(block.key, 'title')"
                      >
                        {{ block.title }}
                      </div>
                      <div
                        class="roll-pre roll-editable"
                        @click.stop="focusField(block.key, 'body')"
                      >
                        {{ (block.body ?? '').trim() !== '' ? block.body : t('invoice::invoices.templates.block_body') }}
                      </div>
                    </template>
                  </div>
                </div>
                <p class="roll-drag-hint text-medium-emphasis">
                  {{ t('invoice::invoices.templates.roll_drag_hint') }}
                </p>
              </div>
              <div class="thermal-list">
              <p class="text-body-2 text-medium-emphasis mb-4">
                {{ t('invoice::invoices.templates.thermal_hint') }}
              </p>
              <div
                v-for="(block, index) in blocks"
                :key="block.key"
                class="thermal-row" :id="`row-${block.key}`"
                :class="{ 'is-hidden': !block.visible, 'is-selected': block.key === selectedKey }"
                @click="selectBlock(block.key)"
              >
                <VCheckbox
                  v-model="block.visible"
                  :label="blockLabel(block)"
                  density="compact"
                  hide-details
                  class="thermal-check"
                  @click.stop
                />
                <div class="thermal-size">
                  <VSlider
                    v-model="block.font"
                    :min="MIN_FONT"
                    :max="MAX_FONT"
                    :step="0.05"
                    color="warning"
                    density="compact"
                    hide-details
                  />
                  <span class="thermal-pct">{{ Math.round(block.font * 100) }}%</span>
                </div>
                <VBtn
                  icon="tabler-arrow-up"
                  variant="text"
                  size="small"
                  :disabled="index === 0"
                  @click="moveBlock(index, -1)"
                />
                <VBtn
                  icon="tabler-arrow-down"
                  variant="text"
                  size="small"
                  :disabled="index === blocks.length - 1"
                  @click="moveBlock(index, 1)"
                />
                <VBtn
                  v-if="isCustom(block.key)"
                  icon="tabler-trash"
                  variant="text"
                  size="small"
                  color="error"
                  :aria-label="t('invoice::invoices.templates.delete_block')"
                  @click="removeBlock(block.key)"
                />
              </div>
              <template
                v-for="block in blocks.filter((b) => isCustom(b.key))"
                :key="`fields-${block.key}`"
              >
                <div class="thermal-fields">
                  <VTextField
                    :id="`blk-title-${block.key}`"
                    v-model="block.title"
                    :label="t('invoice::invoices.templates.block_title')"
                    maxlength="80"
                    density="compact"
                    hide-details
                  />
                  <VTextarea
                    :id="`blk-body-${block.key}`"
                    v-model="block.body"
                    :label="t('invoice::invoices.templates.block_body')"
                    maxlength="2000"
                    rows="3"
                    auto-grow
                    density="compact"
                    hide-details
                  />
                </div>
              </template>
              <p class="panel-note text-medium-emphasis mt-4">
                {{ t('invoice::invoices.templates.custom_note') }}
              </p>
              <p class="panel-note text-medium-emphasis mt-4">
                {{ t('invoice::invoices.templates.items_note') }}
              </p>
              </div>
            </div>
          </VCard>
        </VCol>
      </VRow>
    </VContainer>
  </PageStateWrapper>

  <VDialog
    :model-value="previewOpen"
    max-width="960"
    @update:model-value="(open: boolean) => { if (!open) closePreview() }"
  >
    <VCard>
      <VCardTitle class="d-flex align-center justify-space-between">
        <span>{{ t('invoice::invoices.templates.preview') }}</span>
        <div class="d-flex gap-2">
          <VBtn
            variant="outlined"
            size="small"
            prepend-icon="tabler-download"
            @click="downloadPreview"
          >
            {{ t('invoice::invoices.templates.download') }}
          </VBtn>
          <VBtn
            variant="outlined"
            size="small"
            prepend-icon="tabler-external-link"
            @click="openPreviewInTab"
          >
            {{ t('invoice::invoices.templates.open_in_tab') }}
          </VBtn>
          <VBtn
            icon="tabler-x"
            variant="text"
            size="small"
            @click="closePreview"
          />
        </div>
      </VCardTitle>
      <VCardText>
        <iframe
          v-if="previewUrl"
          :src="previewUrl"
          title="PDF preview"
          class="preview-frame"
        />
      </VCardText>
    </VCard>
  </VDialog>
</template>

<style scoped>
.preview-frame {
  width: 100%;
  height: 75vh;
  border: 1px solid rgb(120 130 140 / 30%);
  border-radius: 6px;
}

.thermal {
  max-width: 560px;
}

.thermal-row {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 4px 0;
  border-bottom: 1px solid rgb(120 130 140 / 20%);
}

.thermal-row.is-hidden {
  opacity: 0.5;
}

.thermal-fields {
  display: grid;
  gap: 10px;
  padding: 8px 0 12px 8px;
  border-bottom: 1px solid rgb(120 130 140 / 20%);
}

.thermal-editor {
  display: flex;
  flex-wrap: wrap;
  gap: 24px;
  align-items: flex-start;
}

.thermal-list {
  flex: 1 1 360px;
  min-width: 0;
}

.thermal-row.is-selected,
.block-toggle.is-selected {
  background: rgb(255 200 120 / 18%);
  border-radius: 6px;
}

.block-toggle {
  padding: 2px 6px;
  cursor: pointer;
}

.roll-wrap {
  padding: 16px;
  background: #eef2f6;
  border-radius: 8px;
  flex: 0 0 auto;
}

.roll-caption {
  font-size: 0.8rem;
  margin-bottom: 8px;
}

.roll {
  position: relative;
  min-height: 200px;
  padding: 8px 4px 12px;
  background: #fff;
  color: #111;
  box-shadow: 0 2px 10px rgb(0 0 0 / 18%);
  font-family: 'Cairo', system-ui, sans-serif;
  line-height: 1.35;
}

.roll-block {
  position: relative;
  padding: 3px 4px;
  margin: 2px 0;
  border: 1px dashed transparent;
  cursor: grab;
  word-break: break-word;
}

.roll-block:hover {
  border-color: #f0a050;
}

.roll-block.is-selected {
  border-color: #e07b00;
  background: rgb(255 200 120 / 14%);
}

.roll-block.is-hidden {
  display: none;
}

.roll-block.is-drop:hover {
  border-top: 2px solid #e07b00;
}

.roll-center {
  text-align: center;
}

.roll-bold {
  font-weight: 700;
}

.roll-small {
  font-size: 0.85em;
  color: #555;
}

.roll-row {
  display: flex;
  justify-content: space-between;
  gap: 6px;
}

.roll-pre {
  white-space: pre-line;
}

.roll-logo {
  width: 48px;
  height: 48px;
  margin: 0 auto;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 1px dashed #999;
  font-size: 9px;
  color: #666;
}

.roll-qr {
  width: 64px;
  height: 64px;
  margin: 0 auto;
  display: grid;
  place-items: center;
  border: 1px solid #111;
  font-size: 10px;
}

.roll-tools {
  position: absolute;
  top: -14px;
  right: -8px;
  z-index: 2;
  display: flex;
  gap: 2px;
  padding: 1px;
  background: #fff;
  border: 1px solid #e07b00;
  border-radius: 4px;
}

.roll-tools button {
  padding: 2px 4px;
  cursor: pointer;
  background: none;
  border: 0;
}

.roll-tools button:disabled {
  opacity: 0.3;
  cursor: default;
}

.roll-hidden-tag {
  font-size: 9px;
  color: #888;
}

.roll-drag-hint {
  font-size: 0.75rem;
  margin-top: 8px;
  max-width: 260px;
}

.thermal-check {
  flex: 0 0 200px;
}

.thermal-size {
  flex: 1 1 auto;
  display: flex;
  align-items: center;
  gap: 8px;
}

.thermal-pct {
  width: 44px;
  font-size: 13px;
  color: #516174;
  text-align: right;
}

.editor {
  display: flex;
  gap: 20px;
  align-items: flex-start;
  flex-wrap: wrap;
}

.canvas-wrap {
  padding: 20px;
  background: #eef2f6;
  border-radius: 8px;
  overflow: auto;
  max-width: 100%;
}

.page-canvas {
  position: relative;
  background: #ffffff;
  box-shadow: 0 2px 12px rgb(0 0 0 / 18%);
  user-select: none;
  touch-action: none;
}

.pg-block {
  position: absolute;
  box-sizing: border-box;
  border: 1px dashed rgb(245 124 0 / 70%);
  background: rgb(245 124 0 / 6%);
  cursor: move;
  overflow: hidden;
}

.pg-block.is-selected {
  border: 2px solid #f57c00;
  background: rgb(245 124 0 / 14%);
  z-index: 2;
}

.pg-block.is-hidden {
  border-color: rgb(120 130 140 / 60%);
  background: rgb(120 130 140 / 6%);
  opacity: 0.45;
}

.pg-label {
  position: absolute;
  top: 0;
  left: 0;
  padding: 0 4px;
  background: #f57c00;
  color: #ffffff;
  font-size: 10px;
  line-height: 14px;
  white-space: nowrap;
}

.pg-sample {
  padding: 16px 4px 2px;
  color: #516174;
  white-space: pre-line;
  line-height: 1.25;
  overflow: hidden;
}

.pg-handle {
  position: absolute;
  right: 0;
  bottom: 0;
  width: 12px;
  height: 12px;
  background: #f57c00;
  cursor: nwse-resize;
}

.panel {
  flex: 1 1 260px;
  max-width: 320px;
  min-width: 240px;
}

.panel-title {
  font-weight: 600;
  margin-bottom: 8px;
}

.panel-label {
  margin: 14px 0 4px;
  font-size: 13px;
  color: #516174;
}

.pos-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
}

.panel-note {
  margin-top: 18px;
  font-size: 13px;
}
</style>
