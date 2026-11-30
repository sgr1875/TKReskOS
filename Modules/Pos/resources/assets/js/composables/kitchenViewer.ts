import {
  getConfiguration,
  getOrders,
  moveToNextStatus,
  setKitchenOrderVip,
} from '@/modules/pos/api/kitchenViewer.api.ts'

export function useKitchenViewer() {
  return { getOrders, getConfiguration, moveToNextStatus, setKitchenOrderVip }
}
