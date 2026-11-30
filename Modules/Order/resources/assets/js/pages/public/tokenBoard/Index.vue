<script lang="ts" setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { type PublicToken, publicTokenBoard } from '@/modules/order/api/publicTokenBoard.api.ts'

// TV counter display for one branch. Polls the token list every few seconds and announces each
// token once, when it turns ready. The large number is the token called most recently.
const REFRESH_MS = 3000
const CAFE_NAME = 'The Thaayar Cafe'

const route = useRoute()
const branchId = String(route.params.branchId ?? '')

const branchName = ref('')
const tokens = ref<PublicToken[]>([])
const loaded = ref(false)
const connectionLost = ref(false)
// Browsers only allow speech and sound after the first click or key press on the page.
const unlocked = ref(false)
const nowServing = ref<string | null>(null)

// Tokens already known to be ready. Tokens ready before the page opened are not announced.
const knownReady = new Set<string>()
let firstLoad = true
let timer: number | undefined
let audioContext: AudioContext | null = null

const preparing = computed(() => tokens.value.filter((t) => t.status === 'preparing'))
const ready = computed(() => tokens.value.filter((t) => t.status === 'ready'))
const servingToken = computed(() => {
  const current = tokens.value.find((t) => t.token === nowServing.value)
  return current ?? ready.value[ready.value.length - 1] ?? null
})

function speak(text: string) {
  if (!unlocked.value || !('speechSynthesis' in window)) return
  window.speechSynthesis.cancel()
  const utterance = new SpeechSynthesisUtterance(text)
  utterance.rate = 0.95
  window.speechSynthesis.speak(utterance)
}

function chime() {
  if (!unlocked.value || !audioContext) return
  const context = audioContext
  ;[880, 1175].forEach((frequency, index) => {
    const oscillator = context.createOscillator()
    const gain = context.createGain()
    const start = context.currentTime + index * 0.15
    oscillator.frequency.setValueAtTime(frequency, start)
    gain.gain.setValueAtTime(0.0001, start)
    gain.gain.exponentialRampToValueAtTime(0.15, start + 0.01)
    gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.13)
    oscillator.connect(gain)
    gain.connect(context.destination)
    oscillator.start(start)
    oscillator.stop(start + 0.14)
  })
}

function announce(newlyReady: PublicToken[]) {
  if (!newlyReady.length) return
  chime()
  const numbers = newlyReady.map((t) => t.token)
  nowServing.value = numbers[numbers.length - 1] ?? null
  const list = numbers.join(', ')
  const text = numbers.length === 1
    ? `Token ${list} is ready. Please collect your order.`
    : `Tokens ${list} are ready. Please collect your orders.`
  window.setTimeout(() => speak(text), 500)
}

async function refresh() {
  try {
    const { data } = await publicTokenBoard(branchId)
    branchName.value = data.body.branch_name
    tokens.value = data.body.tokens
    connectionLost.value = false

    const newlyReady = data.body.tokens.filter((t) => t.status === 'ready' && !knownReady.has(t.token))
    data.body.tokens.forEach((t) => {
      if (t.status === 'ready') knownReady.add(t.token)
    })
    // Tokens that left the board (collected or cancelled) are forgotten.
    const active = new Set(data.body.tokens.map((t) => t.token))
    knownReady.forEach((token) => {
      if (!active.has(token)) knownReady.delete(token)
    })

    if (!firstLoad) announce(newlyReady)
    firstLoad = false
  } catch {
    connectionLost.value = true
  } finally {
    loaded.value = true
  }
}

function unlock() {
  if (unlocked.value) return
  unlocked.value = true
  const AudioCtor = window.AudioContext || (window as any).webkitAudioContext
  if (AudioCtor) {
    audioContext = new AudioCtor()
    audioContext.resume().catch(() => undefined)
  }
  speak('Announcements on.')
}

onMounted(() => {
  window.addEventListener('pointerdown', unlock)
  window.addEventListener('keydown', unlock)
  refresh()
  timer = window.setInterval(refresh, REFRESH_MS)
})

onBeforeUnmount(() => {
  window.removeEventListener('pointerdown', unlock)
  window.removeEventListener('keydown', unlock)
  if (timer) window.clearInterval(timer)
  if ('speechSynthesis' in window) window.speechSynthesis.cancel()
  audioContext?.close().catch(() => undefined)
  audioContext = null
})
</script>

<template>
  <div class="tv">
    <header class="tv__header">
      <div class="tv__brand">{{ CAFE_NAME }}</div>
      <div class="tv__branch">{{ branchName }}</div>
      <span
        class="tv__live"
        :class="{ 'tv__live--muted': !unlocked }"
      >
        <template v-if="connectionLost">Connection lost. Retrying…</template>
        <template v-else-if="!unlocked">Click anywhere to turn on announcements</template>
        <template v-else>Live · announcements on</template>
      </span>
    </header>

    <div
      v-if="loaded && !branchName && !connectionLost"
      class="tv__empty"
    >
      Branch not found.
    </div>

    <template v-else>
      <section class="tv__serving">
        <div class="tv__panel">
          <div class="tv__panel-title">Token No.</div>
          <div
            class="tv__number"
            :class="{ 'tv__number--idle': !servingToken }"
          >
            {{ servingToken?.token ?? '—' }}
          </div>
          <div class="tv__panel-sub">
            {{ servingToken ? (servingToken.is_vip ? 'VIP · please collect' : 'please collect your order') : 'Waiting for the next order' }}
          </div>
        </div>
        <div class="tv__serving-bar">Now Serving</div>
      </section>

      <section class="tv__columns">
        <div class="tv__col tv__col--ready">
          <h2>Ready for pickup</h2>
          <div class="tv__tokens">
            <div
              v-for="t in ready"
              :key="t.token"
              class="tv__chip tv__chip--ready"
              :class="{ 'tv__chip--vip': t.is_vip }"
            >
              <span
                v-if="t.is_vip"
                class="tv__vip"
              >VIP</span>
              {{ t.token }}
            </div>
            <p
              v-if="!ready.length"
              class="tv__none"
            >
              None yet
            </p>
          </div>
        </div>

        <div class="tv__col">
          <h2>Being prepared</h2>
          <div class="tv__tokens">
            <div
              v-for="t in preparing"
              :key="t.token"
              class="tv__chip"
              :class="{ 'tv__chip--vip': t.is_vip }"
            >
              <span
                v-if="t.is_vip"
                class="tv__vip"
              >VIP</span>
              {{ t.token }}
            </div>
            <p
              v-if="!preparing.length"
              class="tv__none"
            >
              None
            </p>
          </div>
        </div>
      </section>
    </template>
  </div>
</template>

<style scoped>
/* Kiosk palette: green and saffron, with gold accents from the token card design. */
.tv {
  min-height: 100vh;
  padding: 0 0 20px;
  color: #fff7e0;
  font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
  background: radial-gradient(circle at 20% 0%, #2bb35e 0%, #0b6b36 55%, #075429 100%);
  background-attachment: fixed;
}

.tv__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 14px 28px;
  background: linear-gradient(180deg, #1fa055 0%, #0e7a3e 55%, #075429 100%);
  border-bottom: 4px solid #ff9933;
  box-shadow: 0 4px 14px rgba(0, 0, 0, 0.25), inset 0 1px 0 rgba(255, 255, 255, 0.35);
  margin-bottom: 20px;
}

.tv__brand {
  font-family: Rockwell, 'Rockwell Extra Bold', Georgia, serif;
  font-size: 34px;
  font-weight: 800;
  color: #ffe9a8;
  text-shadow: 0 2px 0 #7a4a10, 0 3px 6px rgba(0, 0, 0, 0.4);
  letter-spacing: 0.02em;
}

.tv__branch {
  font-size: 18px;
  opacity: 0.9;
}

.tv__live {
  padding: 8px 14px;
  border-radius: 999px;
  background: rgba(0, 0, 0, 0.28);
  font-weight: 600;
  font-size: 15px;
}

.tv__live--muted {
  background: #ff9933;
  color: #1b2a20;
  font-weight: 700;
}

.tv__empty {
  padding: 60px;
  text-align: center;
  font-size: 24px;
}

/* Hero: token number in the gold 3D slab-serif style, under a "Now Serving" bar. */
.tv__serving {
  max-width: 1100px;
  margin: 0 auto 24px;
  border-radius: 28px;
  padding: 10px;
  background: linear-gradient(180deg, #ffd66b 0%, #d9951f 45%, #9a5b0c 100%);
  box-shadow: 0 14px 30px rgba(0, 0, 0, 0.4);
}

.tv__panel {
  border-radius: 20px;
  padding: 18px 24px 26px;
  text-align: center;
  background: radial-gradient(circle at 50% 0%, #6b2a0c 0%, #3a1505 70%, #220a02 100%);
  box-shadow: inset 0 0 0 3px #e7b04a, inset 0 0 40px rgba(0, 0, 0, 0.6);
}

.tv__panel-title {
  font-family: Rockwell, Georgia, serif;
  font-size: 30px;
  color: #ffd66b;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}

.tv__number {
  font-family: Rockwell, 'Rockwell Extra Bold', 'Arial Black', Georgia, serif;
  font-size: min(42vw, 360px);
  font-weight: 900;
  line-height: 1.02;
  color: #ffe38a;
  /* Extruded 3D relief: stacked dark layers toward bottom-right, then a soft shadow. */
  text-shadow:
    1px 1px 0 #f5c451,
    2px 2px 0 #d89a2a,
    3px 3px 0 #b5751a,
    4px 4px 0 #8a520f,
    5px 5px 0 #6a3c0a,
    6px 6px 0 #4a2706,
    7px 7px 0 #331a04,
    10px 14px 18px rgba(0, 0, 0, 0.6);
}

.tv__number--idle {
  font-size: min(18vw, 160px);
  color: #c9a24b;
  text-shadow: 2px 2px 0 #4a2706, 6px 10px 14px rgba(0, 0, 0, 0.5);
}

.tv__panel-sub {
  margin-top: 8px;
  font-size: 22px;
  color: #ffe9b8;
  opacity: 0.9;
}

.tv__serving-bar {
  margin: 10px -10px -10px;
  padding: 14px 0 16px;
  border-radius: 0 0 24px 24px;
  text-align: center;
  font-family: Rockwell, 'Arial Black', Georgia, serif;
  font-size: 40px;
  font-weight: 900;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: #3a1505;
  background: linear-gradient(180deg, #ffb347 0%, #ff9933 50%, #e67e00 100%);
}

.tv__columns {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 24px;
  padding: 0 28px;
  max-width: 1400px;
  margin: 0 auto;
}

.tv__col {
  background: linear-gradient(180deg, #ffffff 0%, #f3faf5 100%);
  border: 1px solid #cfe3d5;
  border-top: 4px solid #ff9933;
  border-radius: 16px;
  padding: 20px;
  color: #1b2a20;
  box-shadow: 0 8px 18px rgba(0, 0, 0, 0.22), inset 0 1px 0 rgba(255, 255, 255, 0.9);
}

.tv__col--ready {
  border-top-color: #0e7a3e;
}

.tv__col h2 {
  font-size: 24px;
  font-weight: 700;
  margin-bottom: 14px;
  color: #075429;
}

.tv__tokens {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}

.tv__chip {
  position: relative;
  min-width: 120px;
  padding: 18px 22px;
  border-radius: 14px;
  background: linear-gradient(180deg, #ffb347 0%, #ff9933 50%, #e67e00 100%);
  color: #1b2a20;
  font-size: 40px;
  font-weight: 800;
  text-align: center;
  box-shadow: 0 10px 20px rgba(0, 0, 0, 0.25), inset 0 1px 0 rgba(255, 255, 255, 0.6);
}

.tv__chip--ready {
  background: linear-gradient(180deg, #1fa055 0%, #0e7a3e 55%, #075429 100%);
  color: #fff;
}

.tv__chip--vip {
  outline: 3px solid #ffd27a;
  outline-offset: 2px;
}

.tv__vip {
  position: absolute;
  top: -11px;
  left: 10px;
  padding: 2px 9px;
  border-radius: 999px;
  background: #075429;
  color: #fff7e0;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.04em;
}

.tv__none {
  color: #5b6b60;
  font-size: 20px;
}
</style>
