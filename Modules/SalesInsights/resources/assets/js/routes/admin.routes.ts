import type { RouteRecordRaw } from 'vue-router'

const adminRoutes: RouteRecordRaw[] = [
  {
    path: 'sales-insights',
    name: 'admin.sales-insights',
    component: () => import('@/modules/salesinsights/pages/admin/sales-insights/Index.vue'),
    meta: { title: 'Sales insights', icon: 'tabler-chart-bar', permission: 'admin.sales_insights.index' },
  },
]

export default adminRoutes
