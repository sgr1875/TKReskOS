<script lang="ts" setup>
import { ref } from 'vue'
import { askStaffAssistant, type StaffAssistantResponse } from '@/modules/report/api/staffAssistant.api.ts'

const question = ref('')
const loading = ref(false)
const result = ref<StaffAssistantResponse | null>(null)
const failed = ref(false)

async function submit() {
  const text = question.value.trim()
  if (!text || loading.value) return
  loading.value = true
  failed.value = false
  try {
    const { data } = await askStaffAssistant(text)
    result.value = data.body
  } catch {
    failed.value = true
    result.value = null
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="staff-assistant">
    <h1>Staff assistant</h1>
    <p class="staff-assistant__hint">
      Answers use only stock, today's sales, and open indents for this branch.
    </p>

    <form
      class="staff-assistant__form"
      @submit.prevent="submit"
    >
      <input
        v-model="question"
        type="text"
        maxlength="500"
        placeholder="For example: what is running low?"
        :disabled="loading"
      >
      <button
        type="submit"
        :disabled="loading || !question.trim()"
      >
        {{ loading ? 'Asking…' : 'Ask' }}
      </button>
    </form>

    <p
      v-if="failed"
      class="staff-assistant__error"
    >
      Could not reach the assistant. Try again.
    </p>

    <template v-if="result">
      <div class="staff-assistant__answer">
        <p v-if="result.answer">{{ result.answer }}</p>
        <p
          v-else
          class="staff-assistant__error"
        >
          {{ result.error }}
        </p>
      </div>

      <div class="staff-assistant__facts">
        <h2>Facts used</h2>
        <ul>
          <li>Low-stock items: {{ result.facts.low_stock.count }}</li>
          <li>Orders today: {{ result.facts.sales_today.orders }} (total {{ result.facts.sales_today.total }})</li>
          <li>Open indents: {{ result.facts.open_indents.count }}</li>
        </ul>
        <table v-if="result.facts.low_stock.items.length">
          <thead>
            <tr>
              <th>Item</th>
              <th>Stock</th>
              <th>Alert at</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="item in result.facts.low_stock.items"
              :key="item.name"
            >
              <td>{{ item.name }}</td>
              <td>{{ item.current_stock }}</td>
              <td>{{ item.alert_quantity }}</td>
            </tr>
          </tbody>
        </table>
        <p class="staff-assistant__hint">As of {{ result.facts.as_of }}</p>
      </div>
    </template>
  </div>
</template>

<style scoped>
.staff-assistant { max-width: 760px; display: flex; flex-direction: column; gap: 16px; }
.staff-assistant__hint { color: #5b6b60; font-size: 14px; }
.staff-assistant__form { display: flex; gap: 8px; }
.staff-assistant__form input { flex: 1; padding: 10px 12px; border: 1px solid #cfe3d5; border-radius: 10px; }
.staff-assistant__form button { padding: 10px 18px; border-radius: 10px; border: 0; color: #1b2a20; font-weight: 700; background: linear-gradient(180deg, #ffb347 0%, #ff9933 50%, #e67e00 100%); }
.staff-assistant__form button:disabled { opacity: 0.6; cursor: default; }
.staff-assistant__answer { background: #fff; border: 1px solid #cfe3d5; border-top: 3px solid #0e7a3e; border-radius: 14px; padding: 16px; }
.staff-assistant__error { color: #b42318; }
.staff-assistant__facts { background: #f3faf5; border-radius: 14px; padding: 16px; }
.staff-assistant__facts table { width: 100%; border-collapse: collapse; margin-top: 8px; }
.staff-assistant__facts th, .staff-assistant__facts td { text-align: left; padding: 6px 8px; border-bottom: 1px solid #cfe3d5; }
</style>
