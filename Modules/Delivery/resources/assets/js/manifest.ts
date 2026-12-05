import type { ModuleManifest } from '@/modules/core/contracts/ModuleManifest.ts'
import adminRoutes from '@/modules/delivery/routes/admin.routes.ts'
import { adminSidebar } from '@/modules/delivery/sidebars/admin.sidebar.ts'

const manifest: ModuleManifest = {
  name: 'delivery',
  routes: [
    {
      target: 'admin',
      routes: adminRoutes,
    },
  ],
  sidebars: [adminSidebar],
}

export default manifest
