import { expect, test } from '@playwright/test'

// Checks the Alt+S shortcut on the WhatsApp bot messages page. It only saves when there is
// a change, so the test edits a message, saves with Alt+S, then restores the original text.

test.describe('WhatsApp bot messages', () => {
  test('Alt+S saves a changed message', async ({ page }) => {
    await page.goto('/admin/online-orders/whatsapp/messages')
    await expect(page.getByRole('button', { name: 'Save messages (Alt+S)' })).toBeVisible()

    const first = page.getByRole('textbox', { name: 'Message text' }).first()
    const original = await first.inputValue()
    await first.fill(`${original} `)

    const save = page.waitForResponse(r => r.url().includes('/whatsapp-orders/templates') && r.request().method() === 'PUT')
    await page.keyboard.press('Alt+s')
    expect((await save).status()).toBe(200)

    // Restore the original text so the test leaves no change behind.
    await first.fill(original)
    const restore = page.waitForResponse(r => r.url().includes('/whatsapp-orders/templates') && r.request().method() === 'PUT')
    await page.keyboard.press('Alt+s')
    expect((await restore).status()).toBe(200)
  })
})
