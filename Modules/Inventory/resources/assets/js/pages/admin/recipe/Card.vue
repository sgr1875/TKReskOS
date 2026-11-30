<script lang="ts" setup>
import { useRoute } from 'vue-router'
import * as api from '@/modules/inventory/api/recipe.api.ts'

const route = useRoute()
const id = Number(route.params.id)

const loading = ref(true)
const error = ref<string | null>(null)
const record = ref<any>(null)
const names = reactive<Record<string, string>>({})

function message(e: any, fallback: string): string {
  return e?.response?.data?.message || fallback
}

const steps = computed<string[]>(() =>
  String(record.value?.card?.method ?? '')
    .split('\n')
    .map((s: string) => s.trim())
    .filter(Boolean),
)

const lineRows = computed(() =>
  (record.value?.lines ?? []).map((l: any) => ({
    name: names[l.type === 'prep' ? `prep:${l.ref}` : `ing:${l.ref}`] ?? '—',
    type: l.type,
    quantity: l.quantity,
    unit: l.unit ?? '',
    loss_pct: l.loss_pct,
  })),
)

const allergens = computed<string[]>(() => record.value?.attributes?.allergens ?? [])

async function load() {
  loading.value = true
  error.value = null
  try {
    const [show, meta] = await Promise.all([api.show(id), api.meta()])
    record.value = show.data.body

    for (const i of meta.data.body.ingredients) names[`ing:${i.id}`] = i.name
    for (const p of meta.data.body.preps) names[`prep:${p.recipe_key}`] = p.name
  } catch (e: any) {
    error.value = message(e, 'Could not load this recipe card.')
  } finally {
    loading.value = false
  }
}

function print() {
  window.print()
}

onMounted(load)
</script>

<template>
  <div>
    <div class="d-flex align-center mb-4 ga-3 d-print-none">
      <VBtn
        variant="text"
        prepend-icon="tabler-arrow-left"
        :to="{ name: 'admin.recipes.edit', params: { id } }"
      >
        Back to editor
      </VBtn>
      <VSpacer />
      <VBtn
        variant="tonal"
        prepend-icon="tabler-printer"
        :disabled="!record"
        @click="print"
      >
        Print
      </VBtn>
    </div>

    <VAlert
      v-if="error"
      class="mb-4"
      type="error"
      variant="tonal"
    >
      {{ error }}
    </VAlert>

    <VProgressLinear
      v-if="loading"
      indeterminate
    />

    <VCard v-else-if="record">
      <VRow no-gutters>
        <VCol
          v-if="record.card.image_url"
          cols="12"
          md="4"
        >
          <VImg
            :src="record.card.image_url"
            :aspect-ratio="4 / 3"
            cover
          />
        </VCol>

        <VCol
          cols="12"
          :md="record.card.image_url ? 8 : 12"
        >
          <VCardTitle class="text-h5 pt-6">
            {{ record.card.name }}
          </VCardTitle>
          <VCardText>
            <div class="d-flex flex-wrap ga-2 mb-4">
              <VChip
                size="small"
                variant="tonal"
              >
                v{{ record.version }} · {{ record.status }}
              </VChip>
              <VChip
                size="small"
                variant="tonal"
              >
                {{ record.kind === 'prep' ? 'Prep' : 'Dish' }}
              </VChip>
              <VChip
                v-if="record.card.cuisine"
                size="small"
                variant="tonal"
              >
                {{ record.card.cuisine }}
              </VChip>
              <VChip
                v-if="record.card.spice_level"
                size="small"
                variant="tonal"
              >
                Spice: {{ record.card.spice_level }}
              </VChip>
              <VChip
                v-if="record.attributes?.dietary_class"
                size="small"
                variant="tonal"
                color="success"
              >
                {{ record.attributes.dietary_class }}
              </VChip>
            </div>

            <p class="mb-2">
              <strong>Makes:</strong>
              {{ record.card.portion_qty }} {{ record.card.portion_unit || 'portion(s)' }}
              <span v-if="record.card.serving_tool">· Serve with {{ record.card.serving_tool }}</span>
            </p>
            <p
              v-if="allergens.length"
              class="mb-2"
            >
              <strong>Allergens:</strong> {{ allergens.join(', ') }}
            </p>
            <p
              v-if="record.attributes"
              class="mb-4"
            >
              <strong>Jain safe:</strong> {{ record.attributes.jain_safe ? 'Yes' : 'No' }}
            </p>
          </VCardText>
        </VCol>
      </VRow>

      <VCardText>
        <h3 class="text-h6 mb-2">Ingredients</h3>
        <VTable
          density="comfortable"
          class="mb-6"
        >
          <thead>
            <tr>
              <th>Item</th>
              <th>Type</th>
              <th class="text-right">Quantity</th>
              <th>Unit</th>
              <th class="text-right">Loss %</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="(line, i) in lineRows"
              :key="i"
            >
              <td>{{ line.name }}</td>
              <td>{{ line.type === 'prep' ? 'Prep' : 'Ingredient' }}</td>
              <td class="text-right">{{ line.quantity }}</td>
              <td>{{ line.unit }}</td>
              <td class="text-right">{{ line.loss_pct }}</td>
            </tr>
            <tr v-if="lineRows.length === 0">
              <td
                colspan="5"
                class="text-center text-medium-emphasis"
              >
                No ingredients yet.
              </td>
            </tr>
          </tbody>
        </VTable>

        <h3 class="text-h6 mb-2">Method</h3>
        <ol
          v-if="steps.length"
          class="mb-6"
        >
          <li
            v-for="(step, i) in steps"
            :key="i"
            class="mb-1"
          >
            {{ step }}
          </li>
        </ol>
        <p
          v-else
          class="text-medium-emphasis mb-6"
        >
          No method written.
        </p>

        <h3 class="text-h6 mb-2">Cost</h3>
        <p
          v-if="record.status === 'draft'"
          class="text-medium-emphasis"
        >
          Cost is calculated when the recipe is published.
        </p>
        <template v-else-if="record.cost">
          <p
            v-if="record.cost.error"
            class="text-error"
          >
            {{ record.cost.error }}
          </p>
          <p v-else>
            Cost per portion: <strong>{{ record.cost.cost_per_portion ?? '—' }}</strong>
            <span v-if="record.cost.estimated">(estimated)</span>
          </p>
        </template>
      </VCardText>
    </VCard>
  </div>
</template>
