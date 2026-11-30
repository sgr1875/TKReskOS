import { expect, test } from '@playwright/test'

// Checks the WhatsApp orders page. Read-only with respect to orders: it opens the cancel
// confirmation but never clicks "Yes, cancel", so no real order is changed and no
// customer receives a WhatsApp message.

test.describe('WhatsApp orders queue', () => {
  test('page loads with the heading and sound/release controls', async ({ page }) => {
    await page.goto('/admin/online-orders/whatsapp')
    await expect(page.locator('h1.wa-title', { hasText: 'WhatsApp orders' })).toBeVisible()
    await expect(page.getByText('Send to kitchen automatically when payment is confirmed')).toBeVisible()
  })

  test('Cancel asks for confirmation inline and can be kept', async ({ page }) => {
    await page.goto('/admin/online-orders/whatsapp')
    const cancel = page.getByRole('button', { name: 'Cancel', exact: true })
    test.skip((await cancel.count()) === 0, 'No unpaid open WhatsApp order to test with.')

    await cancel.first().click()
    await expect(page.getByText('Cancel this order?')).toBeVisible()
    await page.getByRole('button', { name: 'Keep order' }).click()
    await expect(page.getByText('Cancel this order?')).toHaveCount(0)
  })
})
