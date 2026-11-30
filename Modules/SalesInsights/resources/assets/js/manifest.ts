import type { ModuleManifest } from '@/modules/core/contracts/ModuleManifest.ts'
import adminRoutes from '@/modules/salesinsights/routes/admin.routes.ts'
import { adminSidebar } from '@/modules/salesinsights/sidebars/admin.sidebar.ts'

const manifest: ModuleManifest = {
  name: 'salesinsights',
  routes: [
    {
      target: 'admin',
      routes: adminRoutes,
    },
  ],
  sidebars: [adminSidebar],
}

export default manifest
