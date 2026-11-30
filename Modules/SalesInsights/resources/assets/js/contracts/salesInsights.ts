export interface SalesSummary {
  bills: number
  gross_sales: string
  paid_sales: string
  unpaid_sales: string
  guests: string
  average_bill: string
  dine_in_bills: string
  takeaway_bills: string
}

export interface DailySales {
  day: string
  bills: number
  gross_sales: string
}

export interface PaymentMethodTotal {
  method: string
  payments: number
  amount: string
}

export interface SalesOverview {
  from: string
  to: string
  summary: SalesSummary
  daily: DailySales[]
  payments: PaymentMethodTotal[]
}

export interface ProductSales {
  product_id: number
  product: string | null
  units_sold: string
  revenue: string
  bills: number
}

export interface ProductsReport {
  from: string
  to: string
  sort: 'quantity' | 'revenue'
  items: ProductSales[]
}

export interface StockReport {
  out_of_stock: { ingredient: string | null; current_stock: string }[]
  low_stock: { ingredient: string | null; current_stock: string; alert_quantity: string }[]
}

export interface SalesQuery {
  date_from?: string
  date_to?: string
  branch_id?: number
}
