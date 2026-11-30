import type { SidebarList } from '@/modules/core/contracts/SidebarItem.ts'

// Indent has its own workspace (rail icon). Every item here belongs to workspace 'indent'.
export const adminSidebar: SidebarList = {
  target: 'admin',
  items: [
    { key: 'admin.indents.index', exact: true, workspace: 'indent', icon: 'tabler-clipboard-list', label: 'Indents', to: { name: 'admin.indents.index' }, permission: 'admin.indents.index', sort: 1 },
    { key: 'admin.indents.new', exact: true, workspace: 'indent', icon: 'tabler-plus', label: 'New indent', to: { name: 'admin.indents.new' }, permission: 'admin.indents.create', sort: 2 },
    { key: 'admin.indents.templates', exact: true, workspace: 'indent', icon: 'tabler-list-details', label: 'Department templates', to: { name: 'admin.indents.templates' }, permission: 'admin.indent_templates.index', sort: 3 },
    { key: 'admin.indents.store', exact: true, workspace: 'indent', icon: 'tabler-package', label: 'Store queue', to: { name: 'admin.indents.store' }, permission: 'admin.indent_store.index', sort: 4 },
    { key: 'admin.indents.report', exact: true, workspace: 'indent', icon: 'tabler-chart-bar', label: 'Indent report', to: { name: 'admin.indents.report' }, permission: 'admin.indents.index', sort: 5 },
    { key: 'admin.indents.masters', exact: true, workspace: 'indent', icon: 'tabler-settings-2', label: 'Departments & stores', to: { name: 'admin.indents.masters' }, permission: 'admin.indent_masters.index', sort: 4 },
  ],
}
