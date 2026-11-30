<script lang="ts" setup>
import { nextTick, ref } from 'vue'
import { type ChatMessage, sendAssistantChat } from '@/modules/report/api/staffAssistant.api.ts'

// General chat with the local model. Holds no restaurant data; the whole conversation is sent each time.
const messages = ref<ChatMessage[]>([])
const input = ref('')
const sending = ref(false)
const error = ref<string | null>(null)
const log = ref<HTMLElement | null>(null)

async function scrollDown() {
  await nextTick()
  if (log.value) log.value.scrollTop = log.value.scrollHeight
}

async function send() {
  const text = input.value.trim()
  if (!text || sending.value) return
  messages.value.push({ role: 'user', content: text })
  input.value = ''
  sending.value = true
  error.value = null
  scrollDown()
  try {
    const { data } = await sendAssistantChat(messages.value.slice(-40))
    messages.value.push({ role: 'assistant', content: data.body.reply })
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not reach the assistant. Try again.'
    messages.value.pop()
    input.value = text
  } finally {
    sending.value = false
    scrollDown()
  }
}

function clearChat() {
  messages.value = []
  error.value = null
}
</script>

<template>
  <div class="assistant-chat">
    <div class="assistant-chat__head">
      <div>
        <h1>Assistant</h1>
        <p class="assistant-chat__hint">
          Local assistant running on this PC. It cannot see restaurant data. Conversations are not saved.
        </p>
      </div>
      <button
        type="button"
        class="assistant-chat__clear"
        :disabled="sending || !messages.length"
        @click="clearChat"
      >
        New chat
      </button>
    </div>

    <div
      ref="log"
      class="assistant-chat__log"
    >
      <p
        v-if="!messages.length"
        class="assistant-chat__empty"
      >
        Ask a question to start.
      </p>
      <div
        v-for="(m, i) in messages"
        :key="i"
        class="assistant-chat__msg"
        :class="m.role === 'user' ? 'assistant-chat__msg--user' : 'assistant-chat__msg--bot'"
      >
        {{ m.content }}
      </div>
      <div
        v-if="sending"
        class="assistant-chat__msg assistant-chat__msg--bot assistant-chat__msg--pending"
      >
        Thinking…
      </div>
    </div>

    <p
      v-if="error"
      class="assistant-chat__error"
    >
      {{ error }}
    </p>

    <form
      class="assistant-chat__form"
      @submit.prevent="send"
    >
      <input
        v-model="input"
        type="text"
        maxlength="4000"
        placeholder="Type your message"
        :disabled="sending"
      >
      <button
        type="submit"
        :disabled="sending || !input.trim()"
      >
        Send
      </button>
    </form>
  </div>
</template>

<style scoped>
.assistant-chat { max-width: 820px; display: flex; flex-direction: column; gap: 12px; }
.assistant-chat__head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; }
.assistant-chat__hint { color: #5b6b60; font-size: 14px; }
.assistant-chat__clear { padding: 8px 14px; border-radius: 10px; border: 1px solid #cfe3d5; background: #fff; color: #075429; font-weight: 600; }
.assistant-chat__clear:disabled { opacity: 0.5; }
.assistant-chat__log { min-height: 320px; max-height: 60vh; overflow-y: auto; background: #f3faf5; border: 1px solid #cfe3d5; border-radius: 14px; padding: 14px; display: flex; flex-direction: column; gap: 10px; }
.assistant-chat__empty { color: #5b6b60; margin: auto; }
.assistant-chat__msg { max-width: 75%; padding: 10px 14px; border-radius: 14px; white-space: pre-wrap; line-height: 1.45; }
.assistant-chat__msg--user { align-self: flex-end; color: #fff; background: linear-gradient(180deg, #1fa055 0%, #0e7a3e 55%, #075429 100%); }
.assistant-chat__msg--bot { align-self: flex-start; background: #fff; border: 1px solid #cfe3d5; color: #1b2a20; }
.assistant-chat__msg--pending { color: #5b6b60; font-style: italic; }
.assistant-chat__error { color: #b42318; }
.assistant-chat__form { display: flex; gap: 8px; }
.assistant-chat__form input { flex: 1; padding: 10px 12px; border: 1px solid #cfe3d5; border-radius: 10px; }
.assistant-chat__form button { padding: 10px 18px; border-radius: 10px; border: 0; color: #1b2a20; font-weight: 700; background: linear-gradient(180deg, #ffb347 0%, #ff9933 50%, #e67e00 100%); }
.assistant-chat__form button:disabled { opacity: 0.6; }
</style>
