import type { RouteRecordRaw } from 'vue-router'

const adminRoutes: RouteRecordRaw[] = [
  {
    path: 'invoices',
    name: 'admin.invoices',
    meta: {
      title: 'admin::sidebar.invoices',
      icon: 'tabler-file-invoice',
    },
    children: [
      {
        path: '',
        name: 'admin.invoices.index',
        component: () => import('@/modules/invoice/pages/admin/invoice/Index.vue'),
        meta: {
          permission: 'admin.invoices.index',
        },
      },
      {
        path: 'templates',
        name: 'admin.invoices.templates.index',
        component: () => import('@/modules/invoice/pages/admin/invoice/templates/Index.vue'),
        meta: {
          title: 'invoice::invoices.templates.title',
          permission: 'admin.invoice-templates.index',
        },
      },
      {
        path: 'templates/:id/edit',
        name: 'admin.invoices.templates.edit',
        component: () => import('@/modules/invoice/pages/admin/invoice/templates/Editor.vue'),
        meta: {
          title: 'invoice::invoices.templates.edit',
          permission: 'admin.invoice-templates.edit',
        },
      },
      {
        path: ':id/show',
        name: 'admin.invoices.show',
        component: () => import('@/modules/invoice/pages/admin/invoice/Show.vue'),
        meta: {
          title: 'admin::resource.show',
          transParam: { resource: 'invoice::invoices.invoice' },
          permission: 'admin.invoices.show',
        },
      },
    ],
  },
]

export default adminRoutes
