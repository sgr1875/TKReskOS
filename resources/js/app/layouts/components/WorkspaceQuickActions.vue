<script lang="ts" setup>
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useAuth } from '@/modules/auth/composables/auth.ts'

const { t } = useI18n()
const { can } = useAuth()
const router = useRouter()

const actions = computed(() =>
  [
    {
      key: 'pos',
      label: 'POS',
      ariaLabel: t('pos::pos.pos_viewer'),
      icon: 'tabler-cash-register',
      permission: 'admin.pos.index',
      to: { name: 'admin.pos.index' },
      newTab: true,
    },
    {
      key: 'kds',
      label: 'KDS',
      ariaLabel: t('pos::pos.kitchen_viewer'),
      icon: 'tabler-chef-hat',
      permission: 'admin.pos.kitchen_viewer',
      to: { name: 'admin.pos.kitchen_viewer' },
      newTab: true,
    },
    {
      key: 'online-kds',
      label: 'Online KDS',
      ariaLabel: 'Open the online orders kitchen display in a new tab',
      icon: 'tabler-moped',
      permission: 'admin.pos.kitchen_viewer',
      to: { name: 'admin.pos.kitchen_viewer_online' },
      newTab: true,
    },
    {
      key: 'kiosk',
      label: 'Kiosk',
      ariaLabel: 'Open the customer kiosk in a new tab',
      icon: 'tabler-device-tablet',
      permission: 'admin.pos.index',
      href: '/kiosk',
    },
    {
      key: 'website',
      label: 'Website',
      ariaLabel: 'Open the thayar.in cafe website in a new tab',
      icon: 'tabler-world',
      href: 'https://thayar.in',
    },
    {
      key: 'riders',
      label: 'Riders',
      ariaLabel: 'Open the driver app in a new tab',
      icon: 'tabler-motorbike',
      href: '/rider',
    },
    {
      key: 'daily-ops',
      label: 'Daily Ops',
      ariaLabel: 'Open the daily operations page in a new tab',
      icon: 'tabler-calendar-stats',
      permission: 'admin.orders.index',
      href: '/daily-ops',
    },
    {
      key: 'website-orders',
      label: 'Website Orders',
      ariaLabel: 'Open today\'s website orders in a new tab',
      icon: 'tabler-shopping-cart',
      permission: 'admin.orders.index',
      to: { name: 'admin.aggregators.website' },
      newTab: true,
    },
  ].filter((action) => !action.permission || can(action.permission)),
)
</script>

<template>
  <div
    v-if="actions.length"
    class="workspace-quick-actions"
  >
    <div class="workspace-quick-actions__panel">
      <template
        v-for="action in actions"
        :key="action.key"
      >
        <a
          v-if="action.href || action.newTab"
          :aria-label="action.ariaLabel"
          class="workspace-quick-action"
          :class="`workspace-quick-action--${action.key}`"
          :href="action.href ?? router?.resolve(action.to!).href"
          :data-route="action.to?.name"
          rel="noopener"
          target="_blank"
        >
          <span class="workspace-quick-action__icon">
            <VIcon :icon="action.icon" />
          </span>
          <span class="workspace-quick-action__label">{{ action.label }}</span>
        </a>
        <RouterLink
          v-else
          :aria-label="action.ariaLabel"
          class="workspace-quick-action"
          :class="`workspace-quick-action--${action.key}`"
          :to="action.to"
        >
          <span class="workspace-quick-action__icon">
            <VIcon :icon="action.icon" />
          </span>
          <span class="workspace-quick-action__label">{{ action.label }}</span>
        </RouterLink>
      </template>
    </div>
  </div>
</template>

<style lang="scss" scoped>
.workspace-quick-actions {
  flex: 0 0 auto;
  margin-block: 0.75rem 0.625rem;
  padding-inline: 1rem;
}

.workspace-quick-actions__panel {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(6.25rem, 1fr));
  overflow: hidden;
  border: 1px solid var(--forkiva-sidebar-border);
  border-radius: 0.875rem;
  background: rgba(var(--v-theme-on-sidebar-surface), 0.035);
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.025);
}

.workspace-quick-action {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.55rem;
  min-block-size: 3.25rem;
  background: transparent;
  color: var(--forkiva-sidebar-text-color);
  font-size: 0.8125rem;
  font-weight: 750;
  letter-spacing: 0.025em;
  line-height: 1.1rem;
  outline: none;
  padding: 0.625rem 0.75rem;
  text-align: center;
  transition:
    background-color 0.18s ease,
    color 0.18s ease;

  & + & {
    border-inline-start: 1px solid var(--forkiva-sidebar-border);
  }

  &:hover,
  &:focus-visible {
    background: rgba(var(--forkiva-sidebar-accent-rgb), 0.11);
    color: #fff;
  }

  &:focus-visible {
    box-shadow: inset 0 0 0 2px rgb(var(--forkiva-sidebar-accent-rgb));
  }

  &.router-link-active {
    background: rgba(var(--forkiva-sidebar-accent-rgb), 0.13);
    color: #fff;
  }
}

.workspace-quick-action__icon {
  display: grid;
  flex: 0 0 1.625rem;
  block-size: 1.625rem;
  color: rgb(var(--forkiva-sidebar-accent-rgb));
  inline-size: 1.625rem;
  place-items: center;

  .v-icon {
    font-size: 1.35rem;
  }
}

.workspace-quick-action__label {
  flex: 1 1 auto;
  min-inline-size: 0;
}

@media (prefers-reduced-motion: reduce) {
  .workspace-quick-action {
    transition: none;
  }
}
</style>
