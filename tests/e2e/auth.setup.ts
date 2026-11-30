import { expect, test as setup } from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'

// Logs in once and saves the session for the other tests.
// Credentials come only from environment variables, never from this file:
//   FORKIVA_USER  - login identifier (username or email)
//   FORKIVA_PASS  - password
const AUTH_FILE = 'tests/e2e/.auth/admin.json'

setup('log in as admin', async ({ page }) => {
  const user = process.env.FORKIVA_USER
  const pass = process.env.FORKIVA_PASS
  if (!user || !pass) {
    throw new Error('Set FORKIVA_USER and FORKIVA_PASS environment variables before running the tests.')
  }

  await page.goto('/auth/login')
  await page.locator('#login-identifier').fill(user)
  await page.locator('input[type="password"]').first().fill(pass)
  await page.locator('button[type="submit"]').first().click()

  // Only a real dashboard counts as logged in. A bounced redirect back to the login page must fail here.
  await expect(page).toHaveURL(/\/admin(\/|$)/, { timeout: 30_000 })
  await expect(page.getByRole('heading', { name: 'Dashboard' }).first()).toBeVisible({ timeout: 30_000 })

  fs.mkdirSync(path.dirname(AUTH_FILE), { recursive: true })
  // Forkiva keeps the login token in IndexedDB, so the saved state must include it.
  await page.context().storageState({ path: AUTH_FILE, indexedDB: true })
})
