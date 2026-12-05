import type { RouteRecordRaw } from 'vue-router'

const adminRoutes: RouteRecordRaw[] = [
  {
    path: 'delivery',
    name: 'admin.delivery',
    meta: {
      title: 'Delivery',
      icon: 'tabler-truck-delivery',
    },
    children: [
      {
        path: 'dispatch',
        name: 'admin.delivery.dispatch',
        component: () => import('@/modules/delivery/pages/admin/delivery/Dispatch.vue'),
        meta: {
          title: 'Dispatch',
          permission: 'admin.deliveries.index',
        },
      },
      {
        path: 'dashboard',
        name: 'admin.delivery.dashboard',
        component: () => import('@/modules/delivery/pages/admin/delivery/Dashboard.vue'),
        meta: { title: 'Dashboard', permission: 'admin.deliveries.index' },
      },
      {
        path: 'operations',
        name: 'admin.delivery.operations',
        component: () => import('@/modules/delivery/pages/admin/delivery/Operations.vue'),
        meta: { title: 'Operations', permission: 'admin.deliveries.index' },
      },
      {
        path: 'tracking',
        name: 'admin.delivery.tracking',
        component: () => import('@/modules/delivery/pages/admin/delivery/Tracking.vue'),
        meta: { title: 'Driver tracking', permission: 'admin.deliveries.index' },
      },
      {
        path: 'financials',
        name: 'admin.delivery.financials',
        component: () => import('@/modules/delivery/pages/admin/delivery/Financials.vue'),
        meta: { title: 'Financials', permission: 'admin.delivery_riders.index' },
      },
      {
        path: 'pricing',
        name: 'admin.delivery.pricing',
        component: () => import('@/modules/delivery/pages/admin/delivery/Pricing.vue'),
        meta: { title: 'Zones and peak pricing', permission: 'admin.delivery_riders.index' },
      },
      {
        path: 'drivers',
        name: 'admin.delivery.drivers',
        component: () => import('@/modules/delivery/pages/admin/delivery/Drivers.vue'),
        meta: {
          title: 'Drivers and fees',
          permission: 'admin.delivery_riders.index',
        },
      },
    ],
  },
]

export default adminRoutes
