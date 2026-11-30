import type { RouteRecordRaw } from 'vue-router'
import { reportAccessMiddleware } from '@/modules/report/middleware/reportAccess.ts'

const adminRoutes: RouteRecordRaw[] = [
  {
    path: 'assistant',
    name: 'admin.assistant',
    component: () => import('@/modules/report/pages/admin/assistantChat/Index.vue'),
    meta: {
      title: 'Assistant',
      icon: 'tabler-message-chatbot',
      permission: 'admin.reports.index',
      workspace: 'reports',
    },
  },
  {
    path: 'staff-assistant',
    name: 'admin.staff-assistant',
    component: () => import('@/modules/report/pages/admin/staffAssistant/Index.vue'),
    meta: {
      title: 'Staff assistant',
      icon: 'tabler-message-chatbot',
      permission: 'admin.reports.index',
      workspace: 'reports',
    },
  },
  {
    path: 'reports',
    name: 'admin.reports',
    beforeEnter: reportAccessMiddleware,
    meta: {
      title: 'admin::sidebar.reports',
      icon: 'tabler-chart-histogram',
      workspace: 'reports',
    },
    children: [
      {
        path: ':key',
        name: 'admin.reports.show',
        component: () => import('@/modules/report/pages/admin/report/Show.vue'),
        meta: {
          permission: 'admin.reports.index',
        },
      },
    ],
  },
]

export default adminRoutes
