<script lang="ts" setup>
import { ref } from 'vue'
import { http } from '@/modules/core/api/http.ts'

// One CSV import panel for an HRMS resource. The page passes the endpoints and the columns to show.
const props = defineProps<{
  title: string
  help: string
  templateUrl: string
  previewUrl: string
  importUrl: string
  columns: { key: string; label: string }[]
}>()
const emit = defineEmits<{ saved: [] }>()

interface PreviewRow {
  line: number
  action: 'create' | 'update' | 'invalid'
  message: string | null
  [key: string]: unknown
}

const file = ref<File | null>(null)
const rows = ref<PreviewRow[]>([])
const counts = ref({ creates: 0, updates: 0, invalid: 0 })
const previewing = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const notice = ref<string | null>(null)

function errorMessage(e: unknown, fallback: string): string {
  const data = (e as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } }).response?.data
  return data?.errors?.file?.[0] ?? data?.message ?? fallback
}

function pickFile(value: File | File[] | null) {
  file.value = Array.isArray(value) ? (value[0] ?? null) : value
  rows.value = []
  notice.value = null
  error.value = null
}

function formData(): FormData {
  const body = new FormData()
  body.append('file', file.value as File)

  return body
}

async function preview() {
  if (!file.value) return
  previewing.value = true
  error.value = null
  notice.value = null
  try {
    const { data } = await http.post(props.previewUrl, formData())
    rows.value = data.body.rows
    counts.value = { creates: data.body.creates, updates: data.body.updates, invalid: data.body.invalid }
  } catch (e) {
    rows.value = []
    error.value = errorMessage(e, 'Could not read the file.')
  } finally {
    previewing.value = false
  }
}

async function save() {
  if (!file.value || counts.value.invalid > 0 || rows.value.length === 0) return
  saving.value = true
  error.value = null
  try {
    const { data } = await http.post(props.importUrl, formData())
    notice.value = `Added ${data.body.created}, updated ${data.body.updated}.`
    rows.value = []
    file.value = null
    emit('saved')
  } catch (e) {
    error.value = errorMessage(e, 'Could not import the file.')
  } finally {
    saving.value = false
  }
}

async function downloadTemplate() {
  error.value = null
  try {
    const { data } = await http.get(props.templateUrl, { responseType: 'blob' })
    const url = URL.createObjectURL(data)
    const link = document.createElement('a')
    link.href = url
    link.download = props.templateUrl.split('/').pop() ?? 'template.csv'
    link.click()
    URL.revokeObjectURL(url)
  } catch (e) {
    error.value = errorMessage(e, 'Could not download the template.')
  }
}

function cell(row: PreviewRow, key: string): string {
  const value = row[key]

  return value === null || value === undefined || value === '' ? '—' : String(value)
}
</script>

<template>
  <section class="csv-import">
    <div class="csv-import__head">
      <div>
        <h3>{{ title }}</h3>
        <p>{{ help }}</p>
      </div>
      <VBtn
        variant="outlined"
        prepend-icon="tabler-download"
        @click="downloadTemplate"
      >
        Download CSV template
      </VBtn>
    </div>

    <VAlert
      v-if="error"
      type="error"
      variant="tonal"
      density="compact"
      class="mb-3"
    >
      {{ error }}
    </VAlert>
    <VAlert
      v-if="notice"
      type="success"
      variant="tonal"
      density="compact"
      class="mb-3"
      closable
      @click:close="notice = null"
    >
      {{ notice }}
    </VAlert>

    <div class="csv-import__pick">
      <VFileInput
        :model-value="file"
        accept=".csv,.xls,.xlsx"
        label="CSV file"
        density="compact"
        hide-details
        prepend-icon=""
        prepend-inner-icon="tabler-file-spreadsheet"
        @update:model-value="pickFile"
      />
      <VBtn
        color="primary"
        :disabled="!file"
        :loading="previewing"
        @click="preview"
      >
        Preview
      </VBtn>
    </div>

    <div
      v-if="rows.length"
      class="csv-import__preview"
    >
      <p>
        {{ counts.creates }} new, {{ counts.updates }} to update,
        <span :class="{ 'csv-import__bad': counts.invalid > 0 }">{{ counts.invalid }} with errors</span>.
      </p>
      <div class="csv-import__table-wrap">
        <table class="csv-import__table">
          <thead>
            <tr>
              <th>Line</th>
              <th
                v-for="column in columns"
                :key="column.key"
              >
                {{ column.label }}
              </th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in rows"
              :key="row.line"
              :class="{ 'csv-import__bad-row': row.action === 'invalid' }"
            >
              <td>{{ row.line }}</td>
              <td
                v-for="column in columns"
                :key="column.key"
              >
                {{ cell(row, column.key) }}
              </td>
              <td>
                <span v-if="row.action === 'invalid'">{{ row.message }}</span>
                <span v-else>{{ row.action === 'create' ? 'Create' : 'Update' }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div class="csv-import__actions">
        <VBtn
          color="primary"
          :loading="saving"
          :disabled="counts.invalid > 0"
          @click="save"
        >
          Save import
        </VBtn>
        <span
          v-if="counts.invalid > 0"
          class="csv-import__bad"
        >Fix the file and preview again. Nothing is saved while there are errors.</span>
      </div>
    </div>
  </section>
</template>

<style scoped>
.csv-import {
  border: 1px solid #e3ebe5;
  border-top: 3px solid rgb(var(--v-theme-secondary));
  border-radius: 12px;
  padding: 16px;
  margin-top: 16px;
  background: #fff;
}
.csv-import__head {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  align-items: flex-start;
  flex-wrap: wrap;
}
.csv-import__head h3 {
  font-size: 1.05rem;
  font-weight: 650;
}
.csv-import__head p {
  font-size: 0.875rem;
  color: rgb(var(--v-theme-on-surface), 0.7);
  margin-top: 4px;
}
.csv-import__pick {
  display: flex;
  gap: 12px;
  align-items: center;
  margin-top: 12px;
  flex-wrap: wrap;
}
.csv-import__pick :deep(.v-input) {
  min-width: 280px;
  flex: 1;
}
.csv-import__preview {
  margin-top: 16px;
}
.csv-import__preview > p {
  font-size: 0.9rem;
  margin-bottom: 8px;
}
.csv-import__table-wrap {
  overflow-x: auto;
}
.csv-import__table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.875rem;
}
.csv-import__table th,
.csv-import__table td {
  padding: 6px 10px;
  border-bottom: 1px solid #edf2ee;
  text-align: left;
  white-space: nowrap;
}
.csv-import__table th {
  background: #f8fbf9;
  color: #526174;
  font-weight: 650;
}
.csv-import__bad {
  color: #b42a3b;
}
.csv-import__bad-row {
  background: #fde8ea;
}
.csv-import__actions {
  display: flex;
  gap: 12px;
  align-items: center;
  margin-top: 12px;
}
</style>
