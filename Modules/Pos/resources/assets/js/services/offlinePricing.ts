/**
 * Browser mirror of the server order pricing for offline POS (phase 1: dine-in and takeaway, no discounts,
 * no loyalty or free rewards, no delivery charges). Must match Modules/Order/app/Pricing/Pricing.php,
 * PricingItem.php, PricingTax.php and Modules/Order/app/Services/Checkout/CheckoutPricing.php.
 * Every case in offlinePricing.fixture.json is also checked against the PHP engine; the server re-prices on sync.
 */

export type TaxKind = 'inclusive' | 'exclusive'
export type PriceKind = 'fixed' | 'percent'

export interface TaxRule {
  id: number
  name: string
  rate: number
  type: TaxKind
  compound: boolean
  orderTypes: string[]
}

export interface OptionChoice {
  priceType: PriceKind
  price: number
}

export interface PricedLine {
  sellingPrice: number
  qty: number
  taxes: TaxRule[]
  options: OptionChoice[]
  packingCharge: number
}

export interface PricingInput {
  orderType: string
  currency: string
  subunit: number
  globalTaxes: TaxRule[]
  items: PricedLine[]
  packingEnabled: boolean
  takeawayPackingFlat: number
}

export interface TaxLine {
  id: number
  name: string
  rate: number
  type: TaxKind
  amount: number
}

export interface PricedTotals {
  subTotal: number
  productTaxes: number
  globalTaxes: TaxLine[]
  globalTaxTotal: number
  charges: number
  total: number
  lines: { subtotal: number; taxTotal: number; total: number; unitPrice: number }[]
}

export function roundTo(value: number, decimals: number): number {
  const factor = 10 ** decimals
  const rounded = Math.round((Math.abs(value) + Number.EPSILON) * factor) / factor
  const signed = value < 0 ? -rounded : rounded
  return Object.is(signed, -0) ? 0 : signed
}

/** Tax rules that apply to this order type (an empty list means every order type). */
function applies(tax: TaxRule, orderType: string): boolean {
  return tax.orderTypes.length === 0 || tax.orderTypes.includes(orderType)
}

/** Compound taxes are applied after the others, matching sortBy(compound) on the server. */
function orderedTaxes(taxes: TaxRule[]): TaxRule[] {
  return taxes
    .map((tax, index) => ({ tax, index }))
    .sort((a, b) => Number(a.tax.compound) - Number(b.tax.compound) || a.index - b.index)
    .map((entry) => entry.tax)
}

/** Tax amounts on a base, in the same order and with the same compounding as PricingItem::taxes(). */
function taxAmounts(base: number, taxes: TaxRule[]): TaxLine[] {
  const result: TaxLine[] = []
  let running = 0
  for (const tax of taxes) {
    let amount: number
    if (tax.type === 'inclusive') {
      amount = base * (tax.rate / 100)
    } else {
      const taxable = tax.compound ? base + running : base
      amount = taxable * (tax.rate / 100)
    }
    running += amount
    result.push({ id: tax.id, name: tax.name, rate: tax.rate, type: tax.type, amount })
  }
  return result
}

function optionsPrice(line: PricedLine): number {
  return line.options.reduce(
    (sum, option) =>
      sum + (option.priceType === 'fixed' ? option.price : (option.price / 100) * line.sellingPrice),
    0,
  )
}

/** Unit price of a line: selling price plus its option deltas (free lines are not used offline). */
export function unitPrice(line: PricedLine): number {
  return line.sellingPrice + optionsPrice(line)
}

/** Net subtotal of one line: gross divided by 1 + the inclusive tax rates embedded in the price. */
function lineSubtotal(line: PricedLine, globalInclusiveRate: number): number {
  const gross = unitPrice(line) * line.qty
  const inclusiveRate =
    line.taxes
      .filter((tax) => tax.type === 'inclusive')
      .reduce((sum, tax) => sum + tax.rate, 0) + globalInclusiveRate
  return inclusiveRate <= 0 ? gross : gross / (1 + inclusiveRate / 100)
}

export function priceOrder(input: PricingInput): PricedTotals {
  const applicableGlobal = orderedTaxes(input.globalTaxes.filter((tax) => applies(tax, input.orderType)))
  const globalInclusiveRate = applicableGlobal
    .filter((tax) => tax.type === 'inclusive')
    .reduce((sum, tax) => sum + tax.rate, 0)

  const lines = input.items.map((line) => {
    const subtotal = lineSubtotal(line, globalInclusiveRate)
    const applicable = orderedTaxes(line.taxes.filter((tax) => applies(tax, input.orderType)))
    const taxTotal = taxAmounts(subtotal, applicable).reduce((sum, tax) => sum + tax.amount, 0)
    return {
      subtotal,
      taxTotal,
      total: subtotal + taxTotal,
      unitPrice: unitPrice(line),
    }
  })

  const subTotal = lines.reduce((sum, line) => sum + line.subtotal, 0)
  const productTaxes = lines.reduce((sum, line) => sum + line.taxTotal, 0)
  const globalTaxes = taxAmounts(subTotal, applicableGlobal)
  const globalTaxTotal = globalTaxes.reduce((sum, tax) => sum + tax.amount, 0)

  let packing = 0
  if (input.orderType === 'takeaway' && input.items.length > 0) {
    packing = input.items.reduce((sum, line) => sum + line.packingCharge * Math.max(0, line.qty), 0)
    packing += input.takeawayPackingFlat
  }
  const charges = input.packingEnabled && packing > 0 ? roundTo(packing, 2) : 0

  const total = subTotal + productTaxes + globalTaxTotal + charges

  return {
    subTotal,
    productTaxes,
    globalTaxes,
    globalTaxTotal,
    charges,
    total,
    lines,
  }
}

/** Order total as stored and shown: rounded to the currency subunit (PHP_ROUND_HALF_UP). */
export function payableTotal(totals: PricedTotals, subunit: number): number {
  return roundTo(totals.total, subunit)
}
