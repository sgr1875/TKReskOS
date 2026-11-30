import type { ModuleManifest } from '@/modules/core/contracts/ModuleManifest.ts'
import adminRoutes from '@/modules/sms/routes/admin.routes.ts'
import { adminSidebar } from '@/modules/sms/sidebars/admin.sidebar.ts'

const manifest: ModuleManifest = {
  name: 'sms',
  routes: [
    {
      target: 'admin',
      routes: adminRoutes,
    },
  ],
  sidebars: [adminSidebar],
}

export default manifest
