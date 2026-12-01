<script lang="ts" setup>
import { computed, ref } from 'vue'
import { http } from '@/modules/core/api/http.ts'

const props = defineProps<{ item: any }>()

// Click the status to move to the next type: Regular -> VIP -> Corporate -> Regular.
const TYPES = [
  { id: 'regular', name: 'Regular', color: 'grey' },
  { id: 'vip', name: 'VIP', color: 'amber-darken-2' },
  { id: 'corporate', name: 'Corporate', color: 'info' },
]
const busy = ref(false)
const current = computed(() => {
  const id = props.item.customer_type?.id ?? props.item.customer_type ?? 'regular'
  return TYPES.find(t => t.id === id) ?? TYPES[0]
})

async function cycle() {
  if (busy.value) return
  const next = TYPES[(TYPES.findIndex(t => t.id === current.value.id) + 1) % TYPES.length]
  const previous = props.item.customer_type
  props.item.customer_type = { id: next.id, name: next.name }
  busy.value = true
  try {
    await http.patch(`/v1/customers/${props.item.id}/customer-type`, { customer_type: next.id })
  } catch {
    props.item.customer_type = previous
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="d-flex align-center gap-3 pa-2">
    <VAvatar size="32">
      <VImg
        alt=""
        :src="item.profile_photo_url"
      />
    </VAvatar>
    <div class="d-flex flex-column">
      <div class="d-flex align-center gap-2">
        <div class="font-weight-bold">
          {{ item.name }}
        </div>
        <VChip
          v-if="item.customer_type"
          size="small"
          variant="tonal"
          :color="current.color"
          :disabled="busy"
          class="customer-type-chip"
          :title="'Click to change to the next type'"
          @click.stop="cycle"
        >
          {{ current.name }}
        </VChip>
      </div>
      <div
        v-if="item.username"
        class="text-caption mt-1"
      >
        @{{ item.username }}
      </div>
    </div>
  </div>
</template>
