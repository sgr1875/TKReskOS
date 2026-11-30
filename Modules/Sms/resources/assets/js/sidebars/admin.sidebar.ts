import type { SidebarList } from '@/modules/core/contracts/SidebarItem.ts'

// The WhatsApp workspace (rail icon) holds all Evolution configuration in one place.
export const adminSidebar: SidebarList = {
  target: 'admin',
  items: [
    { key: 'admin.evolution.index', exact: true, workspace: 'evolution', icon: 'tabler-settings', label: 'Connection & branches', to: { name: 'admin.evolution.index' }, permission: 'admin.services.index', sort: 1 },
  ],
}
