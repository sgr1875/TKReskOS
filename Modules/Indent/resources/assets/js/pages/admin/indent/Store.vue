<script lang="ts" setup>
import * as api from '@/modules/indent/api/indent.api.ts'
import { formatIndentDateTime } from '@/modules/indent/utils/formatDate.ts'

const loading = ref(false)
const busy = ref(false)
const error = ref<string | null>(null)
const success = ref<string | null>(null)
const queue = ref<any[]>([])
const shortages = ref<any[]>([])
const selected = ref<any>(null)
const quantities = reactive<Record<number, string>>({})

function message(e: any, fallback: string) {
  const d = e?.response?.data

  if (d?.errors) return Object.values(d.errors).flat().join(' ')

  return d?.message || fallback
}

async function load() {
  loading.value = true
  error.value = null

  try {
    const [q, s] = await Promise.all([api.storeQueue(), api.storeShortages()])

    queue.value = q.data.body ?? []
    shortages.value = s.data.body ?? []
  } catch (e: any) {
    error.value = message(e, 'Could not load the store queue.')
  } finally {
    loading.value = false
  }
}

function open(indent: any) {
  selected.value = indent
  success.value = null
  error.value = null

  for (const item of indent.items) {
    quantities[item.id] = ''
  }
}

function outstanding(item: any) {
  return Number(item.reserved_qty) - Number(item.issued_qty)
}

function toLines(onlyPositive: boolean) {
  return selected.value.items
    .map((item: any) => ({ item_id: item.id, quantity: quantities[item.id] || '0' }))
    .filter((line: any) => (onlyPositive ? Number(line.quantity) > 0 : true))
}

async function act(action: () => Promise<any>, done: string) {
  busy.value = true
  error.value = null
  success.value = null

  try {
    const { data } = await action()
    const updated = data.data ?? data

    selected.value = updated
    success.value = done

    for (const item of updated.items) {
      quantities[item.id] = ''
    }

    await load()
  } catch (e: any) {
    error.value = message(e, 'Action failed.')
  } finally {
    busy.value = false
  }
}

const canIssue = computed(() => selected.value?.can?.issue)
const canClose = computed(() => selected.value?.can?.close_short)
const canReceive = computed(() => selected.value?.can?.receive)

onMounted(load)
</script>

<template>
  <div>
    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center">
            Store queue
            <VSpacer />
            <VBtn variant="text" size="small" :loading="loading" @click="load">Refresh</VBtn>
          </VCardTitle>
          <VCardText>
            <VAlert v-if="error" type="error" variant="tonal" class="mb-4" closable @click:close="error = null">{{ error }}</VAlert>

            <VTable density="comfortable">
              <thead>
                <tr>
                  <th>Indent</th>
                  <th>Department</th>
                  <th>Needed by</th>
                  <th>Status</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                <tr v-for="indent in queue" :key="indent.id">
                  <td>{{ indent.number }}</td>
                  <td>{{ indent.department?.name }}</td>
                  <td>{{ formatIndentDateTime(indent.required_at) }}</td>
                  <td><VChip size="small" variant="tonal">{{ indent.status.replace(/_/g, ' ') }}</VChip></td>
                  <td class="text-right">
                    <VBtn size="small" variant="text" @click="open(indent)">Open</VBtn>
                  </td>
                </tr>
                <tr v-if="!loading && queue.length === 0">
                  <td colspan="5" class="text-center text-medium-emphasis">Nothing is waiting on the store.</td>
                </tr>
              </tbody>
            </VTable>
          </VCardText>
        </VCard>
      </VCol>

      <VCol v-if="selected" cols="12">
        <VCard>
          <VCardTitle>{{ selected.number }} · {{ selected.department?.name }}</VCardTitle>
          <VCardText>
            <VAlert v-if="success" type="success" variant="tonal" class="mb-4">{{ success }}</VAlert>

            <VTable density="comfortable" class="mb-4">
              <thead>
                <tr>
                  <th>Item</th>
                  <th>Unit</th>
                  <th class="text-right">Approved</th>
                  <th class="text-right">Reserved</th>
                  <th class="text-right">Issued</th>
                  <th class="text-right">Received</th>
                  <th class="text-right">Returned</th>
                  <th class="text-right">Short</th>
                  <th v-if="canIssue || canReceive" style="width: 140px">Quantity</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in selected.items" :key="item.id">
                  <td>{{ item.ingredient?.name }}</td>
                  <td>{{ item.unit?.symbol }}</td>
                  <td class="text-right">{{ item.approved_qty }}</td>
                  <td class="text-right">{{ item.reserved_qty }}</td>
                  <td class="text-right">{{ item.issued_qty }}</td>
                  <td class="text-right">{{ item.received_qty }}</td>
                  <td class="text-right">{{ item.returned_qty }}</td>
                  <td class="text-right" :class="Number(item.short_qty) > 0 ? 'text-error' : ''">{{ item.short_qty }}</td>
                  <td v-if="canIssue || canReceive">
                    <VTextField
                      v-model="quantities[item.id]"
                      type="number"
                      density="compact"
                      hide-details
                      :placeholder="canIssue ? String(outstanding(item)) : String(Number(item.issued_qty) - Number(item.received_qty) - Number(item.returned_qty))"
                    />
                  </td>
                </tr>
              </tbody>
            </VTable>

            <div class="d-flex flex-wrap ga-2">
              <VBtn v-if="canIssue" color="primary" :loading="busy" @click="act(() => api.issueIndent(selected.id, toLines(true)), 'Stock issued.')">
                Issue selected
              </VBtn>
              <VBtn v-if="canClose" variant="outlined" color="error" :loading="busy" @click="act(() => api.closeShortIndent(selected.id), 'Remaining stock marked short.')">
                Close short
              </VBtn>
              <VBtn v-if="canReceive" color="primary" :loading="busy" @click="act(() => api.receiveIndent(selected.id, toLines(true)), 'Receipt confirmed.')">
                Confirm received
              </VBtn>
              <VBtn v-if="canReceive" variant="outlined" :loading="busy" @click="act(() => api.returnIndent(selected.id, toLines(true)), 'Stock returned to store.')">
                Return unused
              </VBtn>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12">
        <VCard>
          <VCardTitle>Shortages to purchase</VCardTitle>
          <VCardText>
            <VTable density="comfortable">
              <thead>
                <tr>
                  <th>Ingredient</th>
                  <th class="text-right">Short</th>
                  <th class="text-right">Indents</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in shortages" :key="row.ingredient_id">
                  <td>{{ row.name }}</td>
                  <td class="text-right">{{ row.short_qty }}</td>
                  <td class="text-right">{{ row.indents }}</td>
                </tr>
                <tr v-if="!loading && shortages.length === 0">
                  <td colspan="3" class="text-center text-medium-emphasis">No shortages.</td>
                </tr>
              </tbody>
            </VTable>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
