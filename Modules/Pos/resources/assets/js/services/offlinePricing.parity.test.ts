import { describe, expect, it } from 'vitest'
import fixture from './offlinePricing.fixture.json'
import { priceOrder, type PricingInput, type TaxRule } from './offlinePricing.ts'

interface FixtureTax {
  id: number
  rate: number
  type: 'inclusive' | 'exclusive'
  compound: boolean
  orderTypes: string[]
}

interface FixtureOption {
  priceType: 'fixed' | 'percent'
  price: number
}

function toRule(tax: FixtureTax): TaxRule {
  return { ...tax, name: `Tax ${tax.id}` }
}

describe('offline pricing parity with the server fixture', () => {
  for (const testCase of fixture.cases) {
    it(testCase.name, () => {
      const input: PricingInput = {
        orderType: testCase.orderType,
        currency: fixture.currency,
        subunit: 2,
        globalTaxes: (testCase.globalTaxes as FixtureTax[]).map(toRule),
        items: testCase.items.map((line) => ({
          sellingPrice: line.price,
          qty: line.qty,
          taxes: (line.productTaxes as FixtureTax[]).map(toRule),
          options: (line.options as FixtureOption[]).map((option) => ({
            priceType: option.priceType,
            price: option.price,
          })),
          packingCharge: line.packingCharge,
        })),
        packingEnabled: (testCase as { packingEnabled?: boolean }).packingEnabled ?? true,
        takeawayPackingFlat: (testCase as { takeawayPackingFlat?: number }).takeawayPackingFlat ?? 0,
      }

      const totals = priceOrder(input)
      const expected = testCase.expected
      expect(totals.subTotal).toBeCloseTo(expected.subTotal, 4)
      expect(totals.productTaxes).toBeCloseTo(expected.productTaxes, 4)
      expect(totals.globalTaxTotal).toBeCloseTo(expected.globalTaxTotal, 4)
      expect(totals.charges).toBeCloseTo(expected.charges, 4)
      expect(totals.total).toBeCloseTo(expected.total, 4)
    })
  }
})
