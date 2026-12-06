<script lang="ts" setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps<{ form: any }>()
const { t } = useI18n()

const kindItems = computed(() => [
  { title: t('product::products.form.internal_kind.semi_finished'), value: 'semi_finished' },
  { title: t('product::products.form.internal_kind.finished'), value: 'finished' },
])

function setForSale(value: boolean | null) {
  props.form.state.is_for_sale = value !== false
  if (props.form.state.is_for_sale) props.form.state.internal_kind = null
}
</script>

<template>
  <VCard class="mt-3">
    <VCardTitle class="d-flex justify-space-between align-center mb-2">
      <div class="d-flex align-center">
        <VIcon
          class="me-2"
          icon="tabler-packages"
          size="20"
        />
        <span>{{ t('product::products.form.cards.additional') }}</span>
      </div>
    </VCardTitle>
    <VCardText>
      <VRow>
        <VCol cols="12">
          <VSwitch
            :model-value="form.state.is_for_sale !== false"
            color="primary"
            :label="t('product::attributes.products.is_for_sale')"
            @update:model-value="setForSale"
          />
          <div class="text-body-2 text-medium-emphasis">
            {{ t('product::products.form.not_for_sale_help') }}
          </div>
        </VCol>
        <VCol
          v-if="form.state.is_for_sale === false"
          cols="12"
        >
          <VSelect
            v-model="form.state.internal_kind"
            :error="!!form.errors.value?.internal_kind"
            :error-messages="form.errors.value?.internal_kind"
            item-title="title"
            item-value="value"
            :items="kindItems"
            :label="t('product::attributes.products.internal_kind')"
          />
        </VCol>
        <VCol cols="12">
          <VTextField
            v-integer-en
            v-model.number="form.state.prep_time_minutes"
            :error="!!form.errors.value?.prep_time_minutes"
            :error-messages="form.errors.value?.prep_time_minutes"
            :label="t('product::attributes.products.prep_time_minutes')"
            max="1440"
            min="0"
          />
        </VCol>
        <VCol cols="12">
          <DatePicker
            v-model="form.state.new_from"
            :error="!!form.errors.value?.new_from"
            :error-messages="form.errors.value?.new_from"
            :label="t('product::attributes.products.new_from')"
            :min="new Date().toLocaleDateString('en-CA')"
            clearable
          />
        </VCol>
        <VCol cols="12">
          <DatePicker
            v-model="form.state.new_to"
            :error="!!form.errors.value?.new_to"
            :error-messages="form.errors.value?.new_to"
            :label="t('product::attributes.products.new_to')"
            :min="new Date().toLocaleDateString('en-CA')"
            clearable
          />
        </VCol>
      </VRow>
    </VCardText>
  </VCard>
</template>
