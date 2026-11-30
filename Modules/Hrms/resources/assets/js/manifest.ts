import type { ModuleManifest } from '@/modules/core/contracts/ModuleManifest.ts'
import adminRoutes from '@/modules/hrms/routes/admin.routes.ts'
import { adminSidebar } from '@/modules/hrms/sidebars/admin.sidebar.ts'

const manifest: ModuleManifest = {
  name: 'hrms',
  routes: [
    {
      target: 'admin',
      routes: adminRoutes,
    },
  ],
  sidebars: [adminSidebar],
}

export default manifest
