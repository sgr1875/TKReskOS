<script lang="ts" setup>
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { useAuth } from '@/modules/auth/composables/auth.ts'
import { toggleActive } from '@/modules/menu/api/menu.api.ts'

const props = defineProps<{ item: any; refresh?: () => void }>()
const { t } = useI18n()
const { can } = useAuth()
const toast = useToast()

// Click the Activation chip to flip the menu between active and inactive.
async function onClick() {
  if (!can('admin.menus.edit')) return
  try {
    await toggleActive(props.item.id)
    props.refresh?.()
  } catch {
    toast.error(t('admin::admin.messages.error', 'Could not change status'))
  }
}
</script>

<template>
  <VChip
    :color="item.is_active ? 'success' : 'error'"
    :style="can('admin.menus.edit') ? 'cursor: pointer' : ''"
    size="small"
    :title="item.is_active ? 'Click to make inactive' : 'Click to make active'"
    @click="onClick"
  >
    <VIcon
      :icon="item.is_active ? 'tabler-check' : 'tabler-x'"
      size="16"
      start
    />
    {{ t(`admin::admin.table.${item.is_active ? 'active' : 'inactive'}`) }}
  </VChip>
</template>
