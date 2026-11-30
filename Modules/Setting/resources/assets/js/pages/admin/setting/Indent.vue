<script lang="ts" setup>
import { useSetting } from '@/modules/setting/composables/setting'

interface Level { name: string, permission: string }
interface Option { value: string, label: string }
interface PermissionRow { key: string, group: string, action: string }

const MAX_LEVELS = 5
const { getSettings, update } = useSetting()

const loading = ref(false)
const saving = ref(false)
const saved = ref(false)
const error = ref<string | null>(null)
const levels = ref<Level[]>([])
const options = ref<Option[]>([])
const permissions = ref<PermissionRow[]>([])

const labelFor = (value: string) => options.value.find(o => o.value === value)?.label ?? value
const canAdd = computed(() => levels.value.length < MAX_LEVELS && options.value.length > levels.value.length)

async function load() {
  loading.value = true
  error.value = null
  try {
    const data = (await getSettings('indent'))?.settings

    levels.value = (data?.approval_levels ?? []).map((l: Level) => ({ name: l.name, permission: l.permission }))
    options.value = data?.approval_permissions ?? []
    permissions.value = data?.permissions ?? []
  } catch {
    error.value = 'Could not load the Indent settings.'
  } finally {
    loading.value = false
  }
}

function addLevel() {
  const unused = options.value.find(o => !levels.value.some(l => l.permission === o.value))

  if (unused) {
    levels.value.push({ name: unused.label.replace(/^Approve: /, ''), permission: unused.value })
  }
}

function move(index: number, by: -1 | 1) {
  const target = index + by

  if (target < 0 || target >= levels.value.length) return
  const copy = [...levels.value]

  ;[copy[index], copy[target]] = [copy[target], copy[index]]
  levels.value = copy
}

function remove(index: number) {
  levels.value.splice(index, 1)
}

async function save() {
  saving.value = true
  error.value = null
  saved.value = false
  try {
    await update('indent', { approval_levels: levels.value })
    saved.value = true
    await load()
  } catch (e: any) {
    const errors = e?.response?.data?.errors

    error.value = errors ? Object.values(errors).flat().join(' ') : 'Could not save the approval chain.'
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardTitle>Approval chain</VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis mb-4">
          Indents are approved one level at a time, from top to bottom. Each level needs its permission. The indent is approved after the last level.
        </p>

        <VAlert v-if="saved" class="mb-4" closable type="success" variant="tonal" @click:close="saved = false">Approval chain saved.</VAlert>
        <VAlert v-if="error" class="mb-4" closable type="error" variant="tonal" @click:close="error = null">{{ error }}</VAlert>

        <div v-if="!loading && !levels.length" class="text-medium-emphasis mb-4">No levels. Add one below.</div>

        <VRow v-for="(level, index) in levels" :key="index" class="align-center">
          <VCol cols="auto" class="text-h6">{{ index + 1 }}</VCol>
          <VCol cols="12" md="4">
            <VTextField v-model="level.name" label="Level name" maxlength="100" />
          </VCol>
          <VCol cols="12" md="5">
            <VSelect v-model="level.permission" :items="options" item-title="label" item-value="value" label="Approved by (permission)" />
          </VCol>
          <VCol cols="auto">
            <VBtn icon="tabler-arrow-up" variant="text" :disabled="index === 0" @click="move(index, -1)" />
            <VBtn icon="tabler-arrow-down" variant="text" :disabled="index === levels.length - 1" @click="move(index, 1)" />
            <VBtn icon="tabler-trash" variant="text" color="error" @click="remove(index)" />
          </VCol>
          <VCol v-if="level.permission" cols="12" class="pt-0 text-medium-emphasis text-caption">
            Approved by anyone who holds <code>{{ level.permission }}</code> ({{ labelFor(level.permission) }}).
          </VCol>
        </VRow>
      </VCardText>
      <VCardActions>
        <VBtn variant="tonal" prepend-icon="tabler-plus" :disabled="!canAdd" @click="addLevel">Add level</VBtn>
        <span v-if="!canAdd && levels.length < MAX_LEVELS" class="ms-3 text-medium-emphasis text-caption">
          Every approval permission is already in the chain.
        </span>
        <VSpacer />
        <VBtn color="primary" :loading="saving" :disabled="loading || !levels.length" @click="save">Save chain</VBtn>
      </VCardActions>
    </VCard>

    <VCard>
      <VCardTitle>Indent permissions</VCardTitle>
      <VCardText>
        <p class="text-medium-emphasis mb-4">
          Grant these to roles in Users &amp; roles. The approval permissions above must also be granted to the people who should approve that level.
        </p>
        <VTable>
          <thead>
            <tr>
              <th>Permission</th>
              <th>Area</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in permissions" :key="row.key">
              <td><code>{{ row.key }}</code></td>
              <td>{{ row.group.replace(/^indent_approval_/, 'approval ').replace(/^indent_masters$/, 'departments & stores').replace(/^indents$/, 'indents').replace(/_/g, ' ') }}</td>
              <td>{{ row.action }}</td>
            </tr>
          </tbody>
        </VTable>
      </VCardText>
    </VCard>
  </div>
</template>
