<script lang="ts" setup>
import { useRoute, useRouter } from 'vue-router'
import * as api from '@/modules/inventory/api/recipe.api.ts'

const route = useRoute()
const router = useRouter()
const id = Number(route.params.id)

const loading = ref(true)
const saving = ref(false)
const error = ref<string | null>(null)
const info = ref<string | null>(null)
const status = ref('draft')
const version = ref(1)
const kind = ref('dish')
const cost = ref<any>(null)
const attributes = ref<any>(null)
const ingredients = ref<any[]>([])
const preps = ref<any[]>([])
const products = ref<any[]>([])

const card = reactive({
  name: '',
  product_id: null as number | null,
  cuisine: '',
  spice_level: '',
  method: '',
  serving_tool: '',
  portion_qty: 1,
  portion_unit: '',
  batch_yield_qty: null as number | null,
  yield_measured: false,
  image_media_id: null as number | null,
  image_url: null as string | null,
})

type Line = { choice: string | null; quantity: number | null; unit: string; loss_pct: number }
const lines = ref<Line[]>([])

const isDraft = computed(() => status.value === 'draft')

const choiceItems = computed(() => [
  { title: 'Ingredients', value: '__hdr1', disabled: true },
  ...ingredients.value.map((i: any) => ({ title: i.name, value: `ing:${i.id}` })),
  { title: 'Preps (published)', value: '__hdr2', disabled: true },
  ...preps.value.map((p: any) => ({ title: p.name, value: `prep:${p.recipe_key}` })),
])

function message(e: any, fallback: string): string {
  return e?.response?.data?.message || fallback
}

function unitFor(choice: string | null): string {
  if (!choice) return ''
  if (choice.startsWith('ing:')) {
    return ingredients.value.find((i: any) => `ing:${i.id}` === choice)?.unit ?? ''
  }

  return preps.value.find((p: any) => `prep:${p.recipe_key}` === choice)?.unit ?? ''
}

function onChoice(line: Line, value: string | null) {
  line.choice = value
  if (!line.unit) line.unit = unitFor(value)
}

async function load() {
  loading.value = true
  error.value = null
  try {
    const [show, meta] = await Promise.all([api.show(id), api.meta()])
    const b = show.data.body
    status.value = b.status
    version.value = b.version
    kind.value = b.kind
    Object.assign(card, b.card)
    cost.value = b.cost
    attributes.value = b.attributes
    ingredients.value = meta.data.body.ingredients
    preps.value = meta.data.body.preps.filter((p: any) => p.recipe_key !== b.recipe_key)
    products.value = meta.data.body.products
    lines.value = b.lines.map((l: any) => ({
      choice: l.type === 'prep' ? `prep:${l.ref}` : `ing:${l.ref}`,
      quantity: l.quantity,
      unit: l.unit ?? '',
      loss_pct: l.loss_pct,
    }))
    if (lines.value.length === 0) addLine()
  } catch (e: any) {
    error.value = message(e, 'Could not load this recipe.')
  } finally {
    loading.value = false
  }
}

const imageFile = ref<File | File[] | null>(null)
const uploadingImage = ref(false)

async function onImagePicked(value: File | File[] | null) {
  const file = Array.isArray(value) ? value[0] : value
  if (!file) return

  uploadingImage.value = true
  error.value = null
  try {
    const { data } = await api.uploadImage(file)
    const media = data.body ?? data.data ?? data
    card.image_media_id = media.id
    card.image_url = media.preview_image_url
    info.value = 'Image uploaded. Save the draft to keep it on this recipe.'
  } catch (e: any) {
    error.value = message(e, 'Image upload failed. Use a JPG, PNG or WebP file.')
  } finally {
    uploadingImage.value = false
    imageFile.value = null
  }
}

function clearImage() {
  card.image_media_id = null
  card.image_url = null
}

const converting = ref(false)
const conversionNotes = ref<{ unmatched: string[]; method: string } | null>(null)

// Fills suggested lines from the photo. Only fills the form; the user saves.
async function convertImageToLines() {
  if (!card.image_media_id) return
  converting.value = true
  error.value = null
  try {
    const { data } = await api.convertImage(card.image_media_id)
    const result = data.body ?? data.data ?? data
    const suggested: Line[] = result.lines.map((l: any) => ({
      choice: l.choice,
      quantity: l.quantity,
      unit: l.unit ?? '',
      loss_pct: 0,
    }))
    if (suggested.length === 0) {
      error.value = 'No ingredients were recognised. Check the photo, or add the lines by hand.'
    } else {
      // Replace blank lines; keep anything already entered.
      const filled = lines.value.filter((l) => l.choice !== null)
      lines.value = [...filled, ...suggested]
      info.value = `${suggested.length} ingredient line(s) suggested from the image. Review them, then save.`
    }
    conversionNotes.value = { unmatched: result.unmatched ?? [], method: result.method ?? '' }
    if (result.method && !card.method) card.method = result.method
  } catch (e: any) {
    error.value = message(e, 'Could not read the image.')
  } finally {
    converting.value = false
  }
}

function addLine() {
  lines.value.push({ choice: null, quantity: null, unit: '', loss_pct: 0 })
}

function removeLine(i: number) {
  lines.value.splice(i, 1)
}

async function save(): Promise<boolean> {
  saving.value = true
  error.value = null
  info.value = null
  try {
    const payload = {
      card: {
        ...card,
        name: card.name,
        product_id: card.product_id || null,
        batch_yield_qty: card.batch_yield_qty === null || card.batch_yield_qty === ('' as any) ? null : card.batch_yield_qty,
      },
      lines: lines.value
        .filter((l) => l.choice && l.quantity)
        .map((l) => ({
          type: l.choice!.startsWith('prep:') ? 'prep' : 'ingredient',
          ref: l.choice!.split(':').slice(1).join(':'),
          quantity: l.quantity,
          unit: l.unit || unitFor(l.choice),
          loss_pct: l.loss_pct || 0,
        })),
    }
    await api.update(id, payload)
    info.value = 'Draft saved.'
    await load()

    return true
  } catch (e: any) {
    error.value = message(e, 'Could not save the draft.')

    return false
  } finally {
    saving.value = false
  }
}

async function publish() {
  if (!confirm('Publish this version? It will be locked.')) return
  if (!(await save())) return
  try {
    await api.publish(id)
    router.push({ name: 'admin.recipes.index' })
  } catch (e: any) {
    error.value = message(e, 'Could not publish.')
  }
}

async function makeNewVersion() {
  try {
    const res = await api.newVersion(id)
    router.push({ name: 'admin.recipes.edit', params: { id: res.data.body.id } })
  } catch (e: any) {
    error.value = message(e, 'Could not create a new version.')
  }
}

onMounted(load)
</script>

<template>
  <div>
    <div class="d-flex align-center mb-4 ga-3">
      <VBtn
        variant="text"
        prepend-icon="tabler-arrow-left"
        :to="{ name: 'admin.recipes.index' }"
      >
        Recipes
      </VBtn>
      <h2 class="text-h5">
        {{ card.name || 'Recipe' }}
      </h2>
      <VChip
        size="small"
        variant="tonal"
      >
        v{{ version }} · {{ status }} · {{ kind }}
      </VChip>
    </div>

    <VAlert
      v-if="error"
      class="mb-4"
      closable
      type="error"
      variant="tonal"
      @click:close="error = null"
    >
      {{ error }}
    </VAlert>
    <VAlert
      v-if="info"
      class="mb-4"
      closable
      type="success"
      variant="tonal"
      @click:close="info = null"
    >
      {{ info }}
    </VAlert>

    <VProgressLinear
      v-if="loading"
      indeterminate
    />

    <template v-else>
      <VCard class="mb-4">
        <VCardTitle>Recipe image</VCardTitle>
        <VCardText class="d-flex flex-wrap align-center ga-4">
          <VImg
            v-if="card.image_url"
            :src="card.image_url"
            width="200"
            height="150"
            cover
            class="rounded"
          />
          <span
            v-else
            class="text-medium-emphasis"
          >No image uploaded.</span>
          <div
            v-if="isDraft"
            class="d-flex flex-wrap align-center ga-2"
          >
            <VFileInput
              v-model="imageFile"
              accept="image/jpeg,image/png,image/webp"
              label="Upload recipe image"
              density="compact"
              hide-details
              prepend-icon=""
              prepend-inner-icon="tabler-photo"
              style="min-width: 260px"
              :loading="uploadingImage"
              :disabled="uploadingImage || saving"
              @update:model-value="onImagePicked"
            />
            <VBtn
              v-if="card.image_media_id"
              variant="tonal"
              color="primary"
              :loading="converting"
              :disabled="converting || saving || uploadingImage"
              @click="convertImageToLines"
            >
              Convert image to recipe
            </VBtn>
            <VBtn
              v-if="card.image_media_id"
              variant="text"
              color="error"
              :disabled="saving"
              @click="clearImage"
            >
              Remove image
            </VBtn>
          </div>
          <VAlert
            v-if="conversionNotes && conversionNotes.unmatched.length"
            type="warning"
            variant="tonal"
            density="compact"
            class="mt-3"
          >
            <div>These lines from the photo didn't match an ingredient. Add them by hand if needed:</div>
            <ul class="ms-4">
              <li v-for="(u, i) in conversionNotes.unmatched" :key="i">{{ u }}</li>
            </ul>
          </VAlert>
        </VCardText>
      </VCard>
      <VCard class="mb-4">
        <VCardText>
          <p
            v-if="!isDraft"
            class="mb-4 text-medium-emphasis"
          >
            This version is published and locked. Create a new draft version to change it.
          </p>
          <VRow>
            <VCol
              cols="12"
              md="4"
            >
              <VTextField
                v-model="card.name"
                :disabled="!isDraft"
                label="Name (English)"
              />
            </VCol>
            <VCol
              cols="12"
              md="4"
            >
              <VSelect
                v-model="card.product_id"
                clearable
                :disabled="!isDraft"
                item-title="name"
                item-value="id"
                :items="products"
                label="Menu product (dishes)"
              />
            </VCol>
            <VCol
              cols="12"
              md="4"
            >
              <VTextField
                v-model="card.cuisine"
                :disabled="!isDraft"
                label="Cuisine / style"
              />
            </VCol>
            <VCol
              cols="12"
              md="3"
            >
              <VTextField
                v-model="card.spice_level"
                :disabled="!isDraft"
                label="Spice level"
              />
            </VCol>
            <VCol
              cols="12"
              md="3"
            >
              <VTextField
                v-model="card.serving_tool"
                :disabled="!isDraft"
                label="Serving tool"
                placeholder="60 ml ladle, katori, plate"
              />
            </VCol>
            <VCol
              cols="12"
              md="3"
            >
              <VTextField
                v-model.number="card.portion_qty"
                :disabled="!isDraft"
                label="Portion quantity"
                min="0.0001"
                step="0.0001"
                type="number"
              />
            </VCol>
            <VCol
              cols="12"
              md="3"
            >
              <VTextField
                v-model="card.portion_unit"
                :disabled="!isDraft"
                label="Portion unit"
                placeholder="pc, plate, g"
              />
            </VCol>
            <VCol
              cols="12"
              md="4"
            >
              <VTextField
                v-model.number="card.batch_yield_qty"
                :disabled="!isDraft"
                hint="Portions produced by one batch, measured in a test"
                label="Batch yield (portions)"
                min="0"
                persistent-hint
                step="0.0001"
                type="number"
              />
            </VCol>
            <VCol
              cols="12"
              md="4"
            >
              <VCheckbox
                v-model="card.yield_measured"
                :disabled="!isDraft"
                label="Yield was measured in a test batch"
              />
            </VCol>
            <VCol cols="12">
              <VTextarea
                v-model="card.method"
                :disabled="!isDraft"
                label="Method (one step per line)"
                rows="4"
              />
            </VCol>
          </VRow>
        </VCardText>
      </VCard>

      <VCard class="mb-4">
        <VCardTitle>Ingredients and preps</VCardTitle>
        <VCardText>
          <p class="mb-3 text-medium-emphasis">
            Ingredient lines use the ingredient's stock unit. Loss % is trimming, soaking or cooking loss; the cost is grossed up for it.
          </p>
          <VTable density="compact">
            <thead>
              <tr>
                <th>Ingredient or prep</th>
                <th style="width: 130px">
                  Quantity
                </th>
                <th style="width: 110px">
                  Unit
                </th>
                <th style="width: 110px">
                  Loss %
                </th>
                <th />
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(line, i) in lines"
                :key="i"
              >
                <td>
                  <VSelect
                    :model-value="line.choice"
                    :disabled="!isDraft"
                    hide-details
                    density="compact"
                    :items="choiceItems"
                    item-title="title"
                    item-value="value"
                    @update:model-value="(v: string) => onChoice(line, v)"
                  />
                </td>
                <td>
                  <VTextField
                    v-model.number="line.quantity"
                    :disabled="!isDraft"
                    density="compact"
                    hide-details
                    min="0"
                    step="0.0001"
                    type="number"
                  />
                </td>
                <td>
                  <VTextField
                    v-model="line.unit"
                    :disabled="!isDraft"
                    density="compact"
                    hide-details
                  />
                </td>
                <td>
                  <VTextField
                    v-model.number="line.loss_pct"
                    :disabled="!isDraft"
                    density="compact"
                    hide-details
                    max="94.99"
                    min="0"
                    step="0.01"
                    type="number"
                  />
                </td>
                <td>
                  <VBtn
                    v-if="isDraft"
                    icon="tabler-trash"
                    size="small"
                    variant="text"
                    color="error"
                    @click="removeLine(i)"
                  />
                </td>
              </tr>
            </tbody>
          </VTable>
          <VBtn
            v-if="isDraft"
            class="mt-3"
            prepend-icon="tabler-plus"
            variant="tonal"
            @click="addLine"
          >
            Add line
          </VBtn>
        </VCardText>
      </VCard>

      <VCard class="mb-4">
        <VCardTitle>Cost and attributes</VCardTitle>
        <VCardText>
          <template v-if="isDraft">
            <p class="text-medium-emphasis">
              Cost and derived attributes are calculated when the version is published.
            </p>
          </template>
          <template v-else>
            <div
              v-if="cost && cost.error"
              class="text-error mb-2"
            >
              {{ cost.error }}
            </div>
            <div
              v-else-if="cost"
              class="mb-2"
            >
              <div class="text-h6">
                <template v-if="cost.cost_per_portion !== null">
                  ₹{{ Number(cost.cost_per_portion).toFixed(2) }} per portion
                </template>
                <template v-else>
                  No batch yield set
                </template>
              </div>
              <div class="text-medium-emphasis">
                Batch cost ₹{{ Number(cost.batch_cost).toFixed(2) }}.
                {{ cost.estimated ? 'Estimated: the batch yield has not been measured.' : 'Based on a measured batch yield.' }}
              </div>
            </div>
            <div v-if="attributes">
              Dietary: <strong>{{ String(attributes.dietary_class).replace('_', '-') }}</strong>
              · Jain: <strong>{{ attributes.jain_safe ? 'yes' : 'no (contains onion or garlic)' }}</strong>
              · Allergens: <strong>{{ attributes.allergens.length ? attributes.allergens.join(', ') : 'none' }}</strong>
            </div>
          </template>
        </VCardText>
      </VCard>

      <div class="d-flex flex-wrap ga-3">
        <VBtn
          variant="tonal"
          prepend-icon="tabler-eye"
          :to="{ name: 'admin.recipes.card', params: { id } }"
        >
          View card
        </VBtn>
        <template v-if="isDraft">
          <VBtn
            color="primary"
            :loading="saving"
            prepend-icon="tabler-device-floppy"
            @click="save"
          >
            Save draft
          </VBtn>
          <VBtn
            color="success"
            prepend-icon="tabler-lock"
            :disabled="saving"
            @click="publish"
          >
            Publish (lock this version)
          </VBtn>
        </template>
        <VBtn
          v-else
          variant="tonal"
          prepend-icon="tabler-copy"
          @click="makeNewVersion"
        >
          Create new draft version
        </VBtn>
      </div>
    </template>
  </div>
</template>
