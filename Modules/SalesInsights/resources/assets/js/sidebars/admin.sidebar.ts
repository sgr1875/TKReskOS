import type { SidebarList } from '@/modules/core/contracts/SidebarItem.ts'

export const adminSidebar: SidebarList = {
  target: 'admin',
  items: [
    {
      key: 'admin.sales-insights',
      exact: true,
      label: 'Sales insights',
      to: { name: 'admin.sales-insights' },
      icon: 'tabler-chart-bar',
      permission: 'admin.sales_insights.index',
      sort: 50,
    },
  ],
}
