import type { RouteRecordRaw } from 'vue-router'

const adminRoutes: RouteRecordRaw[] = [
  {
    path: 'online-orders',
    name: 'admin.aggregators',
    meta: { title: 'Online orders', icon: 'tabler-moped', workspace: 'aggregators' },
    children: [
      {
        path: 'events',
        name: 'admin.aggregators.events',
        component: () => import('@/modules/order/pages/admin/aggregator/Events.vue'),
        meta: { title: 'Orders and events', permission: 'admin.orders.index' },
      },
      {
        path: 'item-map',
        name: 'admin.aggregators.items',
        component: () => import('@/modules/order/pages/admin/aggregator/ItemMapWorkspace.vue'),
        meta: { title: 'Item map', permission: 'admin.products.index' },
      },
      {
        path: 'whatsapp',
        name: 'admin.aggregators.whatsapp',
        component: () => import('@/modules/order/pages/admin/aggregator/WhatsAppQueue.vue'),
        meta: { title: 'WhatsApp orders', permission: 'admin.orders.index' },
      },
      {
        path: 'website',
        name: 'admin.aggregators.website',
        component: () => import('@/modules/order/pages/admin/aggregator/WebsiteOrders.vue'),
        meta: { title: 'Website orders', permission: 'admin.orders.index' },
      },
      {
        path: 'whatsapp/messages',
        name: 'admin.aggregators.whatsapp-messages',
        component: () => import('@/modules/order/pages/admin/aggregator/WhatsAppTemplates.vue'),
        meta: { title: 'WhatsApp bot messages', permission: 'admin.orders.index' },
      },
    ],
  },
  {
    path: 'packing-serving',
    name: 'admin.packing-serving.index',
    component: () => import('@/modules/order/pages/admin/packingServing/Index.vue'),
    meta: {
      title: 'Packing and serving',
      icon: 'tabler-package',
      permission: 'admin.products.index',
    },
  },
  {
    path: 'orders',
    name: 'admin.orders',
    meta: {
      title: 'admin::sidebar.orders',
      icon: 'tabler-salad',
    },
    children: [
      {
        path: '',
        name: 'admin.orders.index',
        component: () => import('@/modules/order/pages/admin/order/Index.vue'),
        meta: {
          permission: 'admin.orders.index',
        },
      },
      {
        path: ':id/show',
        name: 'admin.orders.show',
        component: () => import('@/modules/order/pages/admin/order/Show.vue'),
        meta: {
          title: 'admin::resource.show',
          transParam: { resource: 'order::orders.order' },
          permission: 'admin.orders.show',
        },
      },
    ],
  },
  {
    path: 'reasons',
    name: 'admin.reasons',
    meta: {
      title: 'admin::sidebar.reasons',
      icon: 'tabler-ban',
    },
    children: [
      {
        path: '',
        name: 'admin.reasons.index',
        component: () => import('@/modules/order/pages/admin/reason/Index.vue'),
        meta: {
          permission: 'admin.reasons.index',
        },
      },
      {
        path: 'create',
        name: 'admin.reasons.create',
        component: () => import('@/modules/order/pages/admin/reason/Create.vue'),
        meta: {
          title: 'admin::resource.create',
          transParam: { resource: 'order::reasons.reason' },
          permission: 'admin.reasons.create',
        },
      },
      {
        path: ':id/edit',
        name: 'admin.reasons.edit',
        component: () => import('@/modules/order/pages/admin/reason/Edit.vue'),
        meta: {
          title: 'admin::resource.edit',
          transParam: { resource: 'order::reasons.reason' },
          permission: 'admin.reasons.edit',
        },
      },
    ],
  },
]

export default adminRoutes
