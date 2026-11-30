import { http } from '@/modules/core/api/http.ts'
import type { ProductsReport, SalesOverview, SalesQuery, StockReport } from '@/modules/salesinsights/contracts/salesInsights.ts'

export const overview = (query: SalesQuery) => http.get('/v1/sales-insights/overview', { params: query })

export const products = (query: SalesQuery & { sort?: 'quantity' | 'revenue'; limit?: number; q?: string }) =>
  http.get('/v1/sales-insights/products', { params: query })

export const stock = (query: Pick<SalesQuery, 'branch_id'>) => http.get('/v1/sales-insights/stock', { params: query })

export type { ProductsReport, SalesOverview, StockReport }
