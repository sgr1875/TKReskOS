<script lang="ts" setup>
import { useRouter } from 'vue-router'
import * as api from '@/modules/inventory/api/recipe.api.ts'

const router = useRouter()
const loading = ref(false)
const error = ref<string | null>(null)
const families = ref<any[]>([])
const ingredients = ref<any[]>([])
const newKind = ref<'dish' | 'prep'>('dish')
const newName = ref('')

const kindItems = [{ title: 'Dish', value: 'dish' }, { title: 'Prep (batter, masala, chutney)', value: 'prep' }]
const dietItems = [
  { title: 'Not set', value: null },
  { title: 'Veg', value: 'veg' },
  { title: 'Non-veg', value: 'non_veg' },
  { title: 'Egg', value: 'egg' },
  { title: 'Vegan', value: 'vegan' },
]

function message(e: any, fallback: string): string {
  return e?.response?.data?.message || fallback
}

async function load() {
  loading.value = true
  error.value = null
  try {
    const [list, meta] = await Promise.all([api.index(), api.meta()])
    families.value = list.data.body
    ingredients.value = meta.data.body.ingredients
  } catch (e: any) {
    error.value = message(e, 'Could not load recipes.')
  } finally {
    loading.value = false
  }
}

async function create() {
  if (!newName.value.trim()) return
  try {
    const res = await api.store({ kind: newKind.value, name: newName.value.trim() })
    newName.value = ''
    router.push({ name: 'admin.recipes.edit', params: { id: res.data.body.id } })
  } catch (e: any) {
    error.value = message(e, 'Could not create the recipe.')
  }
}

const photo = ref<File | File[] | null>(null)
const importingPhoto = ref(false)

// Photo -> draft recipe: upload the image, OCR it, create the draft, save the
// suggested lines and method, then open the card for review.
async function createFromPhoto(value: File | File[] | null) {
  const file = Array.isArray(value) ? value[0] : value
  photo.value = null
  if (!file) return
  if (!newName.value.trim()) {
    error.value = 'Type the recipe name first, then pick the photo.'
    return
  }

  importingPhoto.value = true
  error.value = null
  try {
    const upload = await api.uploadImage(file)
    const mediaId = (upload.data.body ?? upload.data.data ?? upload.data).id

    const conv = await api.convertImage(mediaId)
    const result = conv.data.body ?? conv.data.data ?? conv.data

    const created = await api.store({ kind: newKind.value, name: newName.value.trim() })
    const id = created.data.body.id

    const lines = result.lines.map((l: any) => {
      const isPrep = String(l.choice).startsWith('prep:')
      return {
        type: isPrep ? 'prep' : 'ingredient',
        ref: String(l.choice).split(':').slice(1).join(':'),
        quantity: l.quantity,
        unit: l.unit || '',
        loss_pct: 0,
      }
    })

    await api.update(id, {
      card: {
        name: newName.value.trim(),
        product_id: null,
        portion_qty: 1,
        portion_unit: '',
        method: result.method || null,
        image_media_id: mediaId,
      },
      lines,
    })

    newName.value = ''
    router.push({ name: 'admin.recipes.edit', params: { id } })
  } catch (e: any) {
    error.value = message(e, 'Could not create the recipe from the photo.')
  } finally {
    importingPhoto.value = false
  }
}

async function saveAttributes(ing: any) {
  try {
    await api.setIngredientAttributes(ing.id, {
      dietary_class: ing.dietary_class,
      contains_onion_garlic: ing.contains_onion_garlic,
      allergens: ing.allergens,
    })
    error.value = null
  } catch (e: any) {
    error.value = message(e, 'Could not save the ingredient.')
  }
}

function addAllergen(ing: any, text: string) {
  const v = text.trim().toLowerCase()
  if (v && !ing.allergens.includes(v)) ing.allergens.push(v)
}

const headers = [
  { title: 'Name', key: 'name' },
  { title: 'Kind', key: 'kind' },
  { title: 'Status', key: 'status' },
  { title: 'Version', key: 'version' },
  { title: 'Diet', key: 'dietary_class' },
  { title: 'Cost / portion', key: 'cost' },
  { title: '', key: 'actions', sortable: false },
]

async function removeRecipe(item: any) {
  if (!window.confirm(`Delete the draft "${item.name}"? This cannot be undone.`)) return
  error.value = null
  try {
    await api.destroy(item.id)
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not delete this recipe.')
  }
}

async function retireRecipe(item: any) {
  if (!window.confirm(`Retire "${item.name}"? It stays in history but can no longer be used in new recipes.`)) return
  error.value = null
  try {
    await api.retire(item.id)
    await load()
  } catch (e: any) {
    error.value = message(e, 'Could not retire this recipe.')
  }
}

onMounted(load)
</script>

<template>
  <div>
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

    <VCard class="mb-4">
      <VCardTitle>Recipes</VCardTitle>
      <VCardText>
        <p class="mb-4 text-medium-emphasis">
          Dish and prep recipe cards. A published version is locked. Changes go into a new draft version.
          Veg / non-veg and allergens are calculated from the ingredients.
        </p>
        <div class="d-flex flex-wrap ga-3 align-center">
          <VSelect
            v-model="newKind"
            density="compact"
            hide-details
            :items="kindItems"
            style="max-width: 260px"
          />
          <VTextField
            v-model="newName"
            density="compact"
            hide-details
            label="Name (English)"
            style="max-width: 320px"
            @keyup.enter="create"
          />
          <VBtn
            color="primary"
            prepend-icon="tabler-plus"
            @click="create"
          >
            Create draft
          </VBtn>
          <VFileInput
            v-model="photo"
            accept="image/jpeg,image/png,image/webp"
            label="Create from photo"
            density="compact"
            hide-details
            prepend-icon=""
            prepend-inner-icon="tabler-photo"
            style="max-width: 300px"
            :loading="importingPhoto"
            :disabled="importingPhoto"
            @update:model-value="createFromPhoto"
          />
        </div>
        <p class="mt-2 text-medium-emphasis text-body-2">
          Photo: type the recipe name, then pick a photo of the card. The ingredients and method are filled in from the photo; review them before saving.
        </p>
      </VCardText>
    </VCard>

    <VCard class="mb-4">
      <VDataTable
        :headers="headers"
        :items="families"
        :loading="loading"
        item-value="id"
      >
        <template #item.cost="{ item }">
          {{ item.cost_per_portion !== null ? `₹${Number(item.cost_per_portion).toFixed(2)}` : '—' }}
          <span
            v-if="item.cost_per_portion !== null && !item.yield_measured"
            class="text-medium-emphasis"
          >(estimated)</span>
        </template>
        <template #item.status="{ item }">
          <VChip
            size="small"
            :color="item.status === 'published' ? 'success' : item.status === 'draft' ? 'warning' : 'default'"
            variant="tonal"
          >
            {{ item.status }}
          </VChip>
        </template>
        <template #item.dietary_class="{ item }">
          {{ item.dietary_class ?? '—' }}
        </template>
        <template #item.actions="{ item }">
          <div class="d-flex justify-end ga-1 flex-wrap">
            <VBtn
              size="small"
              variant="text"
              :to="{ name: 'admin.recipes.edit', params: { id: item.id } }"
            >
              Open
            </VBtn>
            <VBtn
              size="small"
              variant="text"
              prepend-icon="tabler-eye"
              :to="{ name: 'admin.recipes.card', params: { id: item.id } }"
            >
              View card
            </VBtn>
            <VBtn
              v-if="item.status === 'draft'"
              size="small"
              variant="text"
              color="error"
              prepend-icon="tabler-trash"
              @click="removeRecipe(item)"
            >
              Delete
            </VBtn>
            <VBtn
              v-else-if="item.status === 'published'"
              size="small"
              variant="text"
              color="warning"
              prepend-icon="tabler-archive"
              @click="retireRecipe(item)"
            >
              Retire
            </VBtn>
          </div>
        </template>
      </VDataTable>
    </VCard>

    <VCard>
      <VCardTitle>Ingredient attributes</VCardTitle>
      <VCardText>
        <p class="mb-4 text-medium-emphasis">
          Set each ingredient's dietary class, onion/garlic and allergens. Recipes derive their flags from these.
        </p>
        <VTable density="compact">
          <thead>
            <tr>
              <th>Ingredient</th>
              <th>Dietary</th>
              <th>Onion / garlic</th>
              <th>Allergens</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="ing in ingredients"
              :key="ing.id"
            >
              <td>{{ ing.name }}</td>
              <td style="min-width: 160px">
                <VSelect
                  v-model="ing.dietary_class"
                  density="compact"
                  hide-details
                  :items="dietItems"
                />
              </td>
              <td>
                <VCheckbox
                  v-model="ing.contains_onion_garlic"
                  density="compact"
                  hide-details
                />
              </td>
              <td style="min-width: 260px">
                <div class="d-flex flex-wrap ga-1 mb-1">
                  <VChip
                    v-for="a in ing.allergens"
                    :key="a"
                    closable
                    size="small"
                    @click:close="ing.allergens = ing.allergens.filter((x: string) => x !== a)"
                  >
                    {{ a }}
                  </VChip>
                </div>
                <VTextField
                  density="compact"
                  hide-details
                  placeholder="Add allergen and press Enter"
                  @keyup.enter="(e: any) => { addAllergen(ing, e.target.value); e.target.value = '' }"
                />
              </td>
              <td>
                <VBtn
                  size="small"
                  variant="tonal"
                  @click="saveAttributes(ing)"
                >
                  Save
                </VBtn>
              </td>
            </tr>
          </tbody>
        </VTable>
      </VCardText>
    </VCard>
  </div>
</template>
