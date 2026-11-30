<script setup lang="ts">
import { computed, ref } from 'vue'

// Calendar pulldown. The model is YYYY-MM-DD (or null); the field shows DD/MMM/YYYY.
const props = defineProps<{ modelValue: string | null; label: string; clearable?: boolean; compact?: boolean }>()
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>()

const MONTH_NAMES = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
const menu = ref(false)

const parts = (iso: string | null) => /^(\d{4})-(\d{2})-(\d{2})/.exec(iso ?? '')

const picker = computed<Date | null>(() => {
  const m = parts(props.modelValue)

  return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null
})

const display = computed(() => {
  const m = parts(props.modelValue)

  return m ? `${m[3]}/${MONTH_NAMES[Number(m[2]) - 1]}/${m[1]}` : ''
})

function pick(value: Date | null) {
  const iso = value
    ? `${value.getFullYear()}-${String(value.getMonth() + 1).padStart(2, '0')}-${String(value.getDate()).padStart(2, '0')}`
    : null
  emit('update:modelValue', iso)
  menu.value = false
}
</script>

<template>
  <VMenu
    v-model="menu"
    :close-on-content-click="false"
    location="bottom start"
  >
    <template #activator="{ props: activator }">
      <VTextField
        :model-value="display"
        :label="label"
        placeholder="DD/MMM/YYYY"
        prepend-inner-icon="tabler-calendar"
        readonly
        :clearable="clearable"
        :density="compact ? 'compact' : 'default'"
        hide-details="auto"
        v-bind="activator"
        @click:clear="emit('update:modelValue', null)"
      />
    </template>
    <VDatePicker
      :model-value="picker"
      show-adjacent-months
      color="primary"
      @update:model-value="pick"
    />
  </VMenu>
</template>
