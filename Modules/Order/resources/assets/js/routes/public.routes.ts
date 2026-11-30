import type { RouteRecordRaw } from 'vue-router'

// Customer status page opened from the WhatsApp link. No login; the token in the URL is the only key.
const publicRoutes: RouteRecordRaw[] = [
  {
    path: '/order-status/:token',
    name: 'public.order_status',
    component: () => import('@/modules/order/pages/public/orderStatus/Index.vue'),
    meta: {
      target: 'public',
      title: 'Order status',
    },
  },
  {
    path: '/tokens/:branchId',
    name: 'public.token_board',
    component: () => import('@/modules/order/pages/public/tokenBoard/Index.vue'),
    meta: {
      target: 'public',
      title: 'Order tokens',
    },
  },
]

export default publicRoutes
