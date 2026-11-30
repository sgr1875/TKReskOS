import type { RouteRecordRaw } from 'vue-router'

const adminRoutes: RouteRecordRaw[] = [
  {
    path: 'whatsapp',
    name: 'admin.evolution',
    meta: { title: 'WhatsApp', icon: 'tabler-brand-whatsapp', workspace: 'evolution' },
    children: [
      {
        path: '',
        name: 'admin.evolution.index',
        component: () => import('@/modules/sms/pages/admin/evolution/Index.vue'),
        meta: { title: 'WhatsApp', permission: 'admin.services.index' },
      },
    ],
  },
]

export default adminRoutes
