import type { ModuleManifest } from '@/modules/core/contracts/ModuleManifest.ts'
import adminRoutes from '@/modules/indent/routes/admin.routes.ts'
import { adminSidebar } from '@/modules/indent/sidebars/admin.sidebar.ts'

const manifest: ModuleManifest = {
  name: 'indent',
  routes: [
    {
      target: 'admin',
      routes: adminRoutes,
    },
  ],
  sidebars: [adminSidebar],
}

export default manifest
