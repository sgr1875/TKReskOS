<script lang="ts" setup>
import { computed, onMounted, ref } from 'vue'
import { useToast } from 'vue-toastification'
import { getOnlineChannels, setOnlineChannel, type OnlineChannel } from '@/modules/order/api/onlineChannels.api.ts'

// Header control: one switch per online channel. Turning a channel off stops new orders from it, and
// Swiggy / Zomato are told through the platform outbox.
const toast = useToast()
const channels = ref<OnlineChannel[]>([])
const available = ref(false)
const busyKey = ref<string | null>(null)

const openCount = computed(() => channels.value.filter(c => c.accepting).length)

onMounted(async () => {
  try {
    channels.value = await getOnlineChannels()
    available.value = channels.value.length > 0
  } catch {
    available.value = false
  }
})

async function toggle(channel: OnlineChannel, accepting: boolean) {
  busyKey.value = channel.key
  try {
    channels.value = await setOnlineChannel(channel.key, accepting)
    toast.success(`${channel.label} orders are ${accepting ? 'open' : 'closed'}.`)
  } catch (e: any) {
    toast.error(e?.response?.data?.message ?? `Could not change ${channel.label}.`)
  } finally {
    busyKey.value = null
  }
}
</script>

<template>
  <VMenu
    v-if="available"
    :close-on-content-click="false"
  >
    <template #activator="{ props }">
      <VBtn
        v-bind="props"
        :color="openCount > 0 ? 'success' : 'error'"
        prepend-icon="tabler-moped"
        size="small"
        variant="tonal"
      >
        Online {{ openCount }}/{{ channels.length }}
      </VBtn>
    </template>

    <VCard min-width="280">
      <VCardTitle class="text-subtitle-1 pt-4">Online ordering</VCardTitle>
      <VList density="comfortable">
        <VListItem
          v-for="channel in channels"
          :key="channel.key"
        >
          <VListItemTitle>{{ channel.label }}</VListItemTitle>
          <VListItemSubtitle>{{ channel.accepting ? 'Accepting orders' : 'Closed to new orders' }}</VListItemSubtitle>
          <template #append>
            <VSwitch
              :disabled="busyKey !== null"
              :loading="busyKey === channel.key"
              :model-value="channel.accepting"
              color="success"
              hide-details
              inset
              @update:model-value="(value) => toggle(channel, !!value)"
            />
          </template>
        </VListItem>
      </VList>
    </VCard>
  </VMenu>
</template>
