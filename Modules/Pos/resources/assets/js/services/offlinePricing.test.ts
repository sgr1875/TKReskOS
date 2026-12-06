import { describe, expect, it } from 'vitest'
import { payableTotal, priceOrder, type PricingInput, type TaxRule } from './offlinePricing.ts'

function tax(overrides: Partial<TaxRule> & Pick<TaxRule, 'id' | 'rate' | 'type'>): TaxRule {
  return { name: `Tax ${overrides.id}`, compound: false, orderTypes: [], ...overrides }
}

function input(overrides: Partial<PricingInput> = {}): PricingInput {
  return {
    orderType: 'dine_in',
    currency: 'INR',
    subunit: 2,
    globalTaxes: [],
    items: [],
    packingEnabled: true,
    takeawayPackingFlat: 0,
    ...overrides,
  }
}

const plainLine = { sellingPrice: 100, qty: 1, taxes: [], options: [], packingCharge: 0 }

describe('offline order pricing mirror', () => {
  it('sums qty x unit price with no tax', () => {
    const totals = priceOrder(input({ items: [{ ...plainLine, qty: 2 }] }))
    expect(totals.subTotal).toBe(200)
    expect(totals.total).toBe(200)
  })

  it('adds an exclusive product tax on the net price', () => {
    const totals = priceOrder(
      input({ items: [{ ...plainLine, taxes: [tax({ id: 1, rate: 5, type: 'exclusive' })] }] }),
    )
    expect(totals.productTaxes).toBeCloseTo(5)
    expect(totals.total).toBeCloseTo(105)
  })

  it('extracts an inclusive product tax from the catalog price', () => {
    const totals = priceOrder(
      input({
        items: [{ sellingPrice: 105, qty: 1, taxes: [tax({ id: 1, rate: 5, type: 'inclusive' })], options: [], packingCharge: 0, }],
      }),
    )
    expect(totals.lines[0].subtotal).toBeCloseTo(100)
    expect(totals.lines[0].taxTotal).toBeCloseTo(5)
    expect(totals.total).toBeCloseTo(105)
  })

  it('compounds a compound tax on the base plus earlier tax', () => {
    const totals = priceOrder(
      input({
        globalTaxes: [
          tax({ id: 2, rate: 5, type: 'exclusive', compound: true }),
          tax({ id: 3, rate: 10, type: 'exclusive' }),
        ],
        items: [{ ...plainLine, qty: 2 }],
      }),
    )
    // Non-compound 10% on 200 = 20; compound 5% on (200 + 20) = 11.
    expect(totals.globalTaxes.map((t) => t.amount)).toEqual([20, 11])
    expect(totals.globalTaxTotal).toBeCloseTo(31)
    expect(totals.total).toBeCloseTo(231)
  })

  it('applies percent options on the selling price and fixed options as-is', () => {
    const totals = priceOrder(
      input({
        items: [
          {
            sellingPrice: 200,
            qty: 1,
            taxes: [],
            options: [
              { priceType: 'percent', price: 10 },
              { priceType: 'fixed', price: 20 },
            ],
            packingCharge: 0,
          },
        ],
      }),
    )
    expect(totals.lines[0].unitPrice).toBeCloseTo(240)
    expect(totals.total).toBeCloseTo(240)
  })

  it('adds takeaway packing per line plus the flat charge when packing is on', () => {
    const totals = priceOrder(
      input({
        orderType: 'takeaway',
        items: [{ ...plainLine, qty: 2, packingCharge: 3 }],
        takeawayPackingFlat: 10,
      }),
    )
    expect(totals.charges).toBe(16)
    expect(totals.total).toBe(216)
  })

  it('drops packing when the packing switch is off', () => {
    const totals = priceOrder(
      input({
        orderType: 'takeaway',
        items: [{ ...plainLine, qty: 2, packingCharge: 3 }],
        takeawayPackingFlat: 10,
        packingEnabled: false,
      }),
    )
    expect(totals.charges).toBe(0)
    expect(totals.total).toBe(200)
  })

  it('skips a tax whose order types do not include this order type', () => {
    const totals = priceOrder(
      input({
        globalTaxes: [tax({ id: 4, rate: 5, type: 'exclusive', orderTypes: ['takeaway'] })],
        items: [plainLine],
      }),
    )
    expect(totals.globalTaxTotal).toBe(0)
    expect(totals.total).toBe(100)
  })

  it('rounds the payable total to the currency subunit', () => {
    expect(payableTotal({ total: 33.335 } as any, 2)).toBe(33.34)
    expect(payableTotal({ total: 33.3 } as any, 2)).toBe(33.3)
  })
})
