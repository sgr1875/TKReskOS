<script lang="ts" setup>
import { onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import {
  createTemplate,
  deleteTemplate,
  duplicateTemplate,
  listTemplates,
  setDefaultTemplate,
} from '@/modules/invoice/api/invoice-template.api.ts'
import type { InvoicePaperSize, InvoiceTemplateSummary } from '@/modules/invoice/api/invoice-template.api.ts'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const toast = useToast()

const paperOptions: { value: InvoicePaperSize; label: string }[] = [
  { value: 'A4', label: 'A4' },
  { value: '58mm', label: '58mm' },
  { value: '80mm', label: '80mm' },
]
const initialPaper = String(route.query.paper ?? 'A4')
const paper = ref<InvoicePaperSize>(paperOptions.some((o) => o.value === initialPaper) ? (initialPaper as InvoicePaperSize) : 'A4')

const loading = ref(false)
const busy = ref(false)
const rows = ref<InvoiceTemplateSummary[]>([])
const newName = ref('')

const errorMessage = (e: any): string => e?.response?.data?.message ?? t('core::errors.an_unexpected_error_occurred')

async function load() {
  loading.value = true
  try {
    rows.value = (await listTemplates(paper.value)).data.body
  } catch (e) {
    toast.error(errorMessage(e))
  } finally {
    loading.value = false
  }
}

async function create() {
  if (!newName.value.trim()) return
  busy.value = true
  try {
    const body = (await createTemplate(newName.value.trim(), paper.value)).data.body
    router.push({ name: 'admin.invoices.templates.edit', params: { id: body.id }, query: { paper: paper.value } })
  } catch (e) {
    toast.error(errorMessage(e))
  } finally {
    busy.value = false
  }
}

async function run(action: () => Promise<unknown>) {
  busy.value = true
  try {
    await action()
    await load()
  } catch (e) {
    toast.error(errorMessage(e))
  } finally {
    busy.value = false
  }
}

const setDefault = (row: InvoiceTemplateSummary) => run(() => setDefaultTemplate(row.id))
const duplicate = (row: InvoiceTemplateSummary) => run(() => duplicateTemplate(row.id))
const remove = (row: InvoiceTemplateSummary) => {
  if (!window.confirm(t('invoice::invoices.templates.delete_confirm'))) return
  return run(() => deleteTemplate(row.id))
}

watch(paper, () => {
  newName.value = ''
  load()
})

onMounted(load)
</script>

<template>
  <VContainer fluid>
    <VRow justify="center">
      <VCol
        cols="12"
        lg="10"
      >
        <VCard class="pa-5">
          <div class="d-flex align-center justify-space-between flex-wrap ga-3 mb-2">
            <h2 class="text-h5">
              {{ t('invoice::invoices.templates.title') }}
            </h2>
          </div>
          <VTabs
            v-model="paper"
            color="primary"
            class="mb-4"
          >
            <VTab
              v-for="option in paperOptions"
              :key="option.value"
              :value="option.value"
            >
              {{ option.label }}
            </VTab>
          </VTabs>
          <p class="text-body-2 text-medium-emphasis mb-5">
            {{ paper === 'A4' ? t('invoice::invoices.templates.default_note') : t('invoice::invoices.templates.thermal_note') }}
          </p>

          <div class="d-flex ga-3 align-center mb-6">
            <VTextField
              v-model="newName"
              :label="t('invoice::invoices.templates.name')"
              :disabled="busy"
              maxlength="120"
              density="compact"
              hide-details
              style="max-width: 360px"
              @keyup.enter="create"
            />
            <VBtn
              color="primary"
              :disabled="busy || !newName.trim()"
              prepend-icon="tabler-plus"
              @click="create"
            >
              {{ t('invoice::invoices.templates.create') }}
            </VBtn>
          </div>

          <VTable
            v-if="rows.length"
            density="comfortable"
          >
            <thead>
              <tr>
                <th>{{ t('invoice::invoices.templates.name') }}</th>
                <th>{{ t('invoice::invoices.templates.default') }}</th>
                <th>{{ t('invoice::invoices.templates.updated') }}</th>
                <th class="text-end" />
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="row in rows"
                :key="row.id"
              >
                <td class="font-weight-medium">
                  {{ row.name }}
                </td>
                <td>
                  <VChip
                    v-if="row.is_default"
                    color="success"
                    size="small"
                    label
                  >
                    {{ t('invoice::invoices.templates.default') }}
                  </VChip>
                </td>
                <td class="text-medium-emphasis">
                  {{ row.updated_at }}
                </td>
                <td class="text-end">
                  <VBtn
                    :to="{ name: 'admin.invoices.templates.edit', params: { id: row.id }, query: { paper: row.paper_size } }"
                    variant="text"
                    size="small"
                    prepend-icon="tabler-edit"
                  >
                    {{ t('invoice::invoices.templates.edit') }}
                  </VBtn>
                  <VBtn
                    v-if="!row.is_default"
                    variant="text"
                    size="small"
                    :disabled="busy"
                    prepend-icon="tabler-star"
                    @click="setDefault(row)"
                  >
                    {{ t('invoice::invoices.templates.set_default') }}
                  </VBtn>
                  <VBtn
                    variant="text"
                    size="small"
                    :disabled="busy"
                    prepend-icon="tabler-copy"
                    @click="duplicate(row)"
                  >
                    {{ t('invoice::invoices.templates.duplicate') }}
                  </VBtn>
                  <VBtn
                    variant="text"
                    size="small"
                    color="error"
                    :disabled="busy"
                    prepend-icon="tabler-trash"
                    @click="remove(row)"
                  >
                    {{ t('invoice::invoices.templates.delete') }}
                  </VBtn>
                </td>
              </tr>
            </tbody>
          </VTable>
          <p
            v-else-if="!loading"
            class="text-medium-emphasis"
          >
            {{ t('invoice::invoices.templates.empty') }}
          </p>
        </VCard>
      </VCol>
    </VRow>
  </VContainer>
</template>
