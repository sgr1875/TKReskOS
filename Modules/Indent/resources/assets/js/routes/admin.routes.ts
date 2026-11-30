import type { RouteRecordRaw } from 'vue-router'

const adminRoutes: RouteRecordRaw[] = [
  {
    path: 'indents',
    name: 'admin.indents',
    meta: { title: 'Indent', icon: 'tabler-clipboard-list', workspace: 'indent' },
    children: [
      {
        path: '',
        name: 'admin.indents.index',
        component: () => import('@/modules/indent/pages/admin/indent/Index.vue'),
        meta: { title: 'Indents', permission: 'admin.indents.index' },
      },
      {
        path: 'new',
        name: 'admin.indents.new',
        component: () => import('@/modules/indent/pages/admin/indent/Form.vue'),
        meta: { title: 'New indent', permission: 'admin.indents.create' },
      },
      {
        path: ':id/edit',
        name: 'admin.indents.edit',
        component: () => import('@/modules/indent/pages/admin/indent/Form.vue'),
        meta: { title: 'Edit indent', permission: 'admin.indents.edit' },
      },
      {
        path: ':id',
        name: 'admin.indents.show',
        component: () => import('@/modules/indent/pages/admin/indent/Show.vue'),
        meta: { title: 'Indent', permission: 'admin.indents.show' },
      },
      {
        path: 'templates',
        name: 'admin.indents.templates',
        component: () => import('@/modules/indent/pages/admin/indent/Templates.vue'),
        meta: { title: 'Department templates', permission: 'admin.indent_templates.index' },
      },
      {
        path: 'store',
        name: 'admin.indents.store',
        component: () => import('@/modules/indent/pages/admin/indent/Store.vue'),
        meta: { title: 'Store queue', permission: 'admin.indent_store.index' },
      },
      {
        path: 'report',
        name: 'admin.indents.report',
        component: () => import('@/modules/indent/pages/admin/indent/Report.vue'),
        meta: { title: 'Indent report', permission: 'admin.indents.index' },
      },
      {
        path: 'masters',
        name: 'admin.indents.masters',
        component: () => import('@/modules/indent/pages/admin/indent/Masters.vue'),
        meta: { title: 'Departments & stores', permission: 'admin.indent_masters.index' },
      },
    ],
  },
]

export default adminRoutes
