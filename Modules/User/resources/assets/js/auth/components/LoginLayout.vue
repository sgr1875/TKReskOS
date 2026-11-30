<script setup lang="ts">
import { useAppStore } from '@/modules/core/stores/appStore.ts'

const appStore = useAppStore()
</script>

<template>
  <VThemeProvider theme="light">
    <main class="login-page">
      <div class="login-panel">
        <section class="login-card">
          <header class="login-branding">
            <RouterLink
              :aria-label="appStore.appName"
              class="login-brand"
              to="/"
            >
              <span class="login-brand__mark">
                <img
                  v-if="appStore.logo"
                  :src="appStore.logo"
                  alt=""
                />
                <VIcon
                  v-else
                  icon="tabler-tools-kitchen-2"
                  size="24"
                />
              </span>
              <span class="login-brand__name">{{ appStore.appName }}</span>
            </RouterLink>
          </header>
          <slot />
        </section>
      </div>
    </main>
  </VThemeProvider>
</template>

<style lang="scss" scoped>
.login-page {
  position: relative;
  isolation: isolate;
  display: grid;
  place-items: center;
  min-block-size: 100dvh;
  padding: 3rem 1.25rem;
  overflow: clip;
  background:
    radial-gradient(circle at 20% 20%, #1fa055 0%, transparent 32%),
    radial-gradient(circle at 80% 80%, #ff9933 0%, transparent 28%),
    linear-gradient(135deg, #04301a, #0b6b36 50%, #04301a);
  color: #fff8ec;
}
.login-page::before,
.login-page::after {
  position: absolute;
  z-index: -1;
  inline-size: 70vw;
  block-size: 70vw;
  border: 1px solid rgb(255 153 51 / 35%);
  border-radius: 50%;
  pointer-events: none;
  content: '';
  animation: login-spin 24s linear infinite;
}
.login-page::before {
  inset-inline-end: 77%;
  inset-block-start: -20vw;
}
.login-page::after {
  inset-inline-start: 77%;
  inset-block-end: -12vw;
  animation-direction: reverse;
}
@keyframes login-spin {
  to {
    transform: rotate(360deg);
  }
}
@media (prefers-reduced-motion: reduce) {
  .login-page::before,
  .login-page::after {
    animation: none;
  }
}
.login-panel {
  inline-size: 100%;
  max-inline-size: 26.25rem;
  min-inline-size: 0;
}
.login-card {
  padding: 1.75rem 2.25rem 2rem;
  border: 1px solid rgb(255 153 51 / 55%);
  border-block-start: 3px solid #ff9933;
  border-radius: 1rem;
  background: linear-gradient(145deg, rgb(6 74 38 / 95%), rgb(4 40 22 / 98%));
  box-shadow:
    10px 10px 30px rgb(0 0 0 / 50%),
    inset 0 0 20px rgb(255 153 51 / 8%);
  color: #fff8ec;
}
.login-card :deep(.v-label),
.login-card :deep(.v-field__input),
.login-card :deep(.v-btn--variant-text) {
  color: #fff8ec;
}
.login-card :deep(.v-field) {
  background: rgb(255 255 255 / 6%);
}
.login-card :deep(.v-field--focused .v-field__outline__start),
.login-card :deep(.v-field--focused .v-field__outline__end) {
  color: #ff9933;
}
.login-card :deep(.v-btn--variant-flat),
.login-card :deep(.v-btn--variant-elevated) {
  background: linear-gradient(90deg, #ff9933, #ffb347, #ff9933) !important;
  color: #2a1700 !important;
  box-shadow: 0 0 12px rgb(255 153 51 / 60%);
}
.login-card :deep(.v-field__append-inner .v-icon),
.login-card :deep(.v-field__prepend-inner .v-icon) {
  color: #ffb347;
}
.login-branding {
  display: flex;
  justify-content: center;
  margin-block-end: 1.75rem;
}
.login-brand {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  color: #fff8ec;
  text-decoration: none;
}
.login-brand__mark {
  display: grid;
  place-items: center;
  inline-size: 2.25rem;
  block-size: 2.25rem;
  color: #ff9933;
}
.login-brand__mark img {
  inline-size: 100%;
  block-size: 100%;
  object-fit: contain;
}
.login-brand__name {
  font-size: 1.5rem;
  line-height: 1;
  font-weight: 750;
  letter-spacing: -0.04em;
}
.login-brand:focus-visible {
  outline: 2px solid #ff9933;
  outline-offset: 5px;
}
@media (max-width: 480px) {
  .login-page {
    padding: 2rem 1rem;
  }
  .login-card {
    padding: 1.5rem 1.5rem 1.75rem;
  }
}
</style>

<style lang="scss">
/* Heading and subtitle come from the slotted LoginForm, so they are styled outside the scoped block. */
.login-heading h1 {
  color: #fff8ec !important;
  text-shadow: 0 0 10px rgb(255 153 51 / 50%);
}
.login-heading p {
  color: #d6ecdc;
}
</style>
