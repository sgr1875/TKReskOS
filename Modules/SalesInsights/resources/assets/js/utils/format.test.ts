import { describe, expect, it } from 'vitest'
import { formatCount, formatRupees } from './format.ts'

describe('sales formatting', () => {
  it('formats rupee amounts with Indian digit grouping', () => {
    expect(formatRupees('10586.65')).toBe('₹10,586.65')
    expect(formatRupees(null)).toBe('₹0.00')
  })

  it('formats counts without currency', () => {
    expect(formatCount('1234.5')).toBe('1,234.5')
    expect(formatCount(undefined)).toBe('0')
  })
})
