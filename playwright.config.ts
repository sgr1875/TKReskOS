import { defineConfig } from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'

// Reads tests/e2e/.env.local (git-ignored) so the login does not depend on terminal variables.
// Lines are KEY=value. Variables already set in the environment win.
const localEnv = path.join(process.cwd(), 'tests', 'e2e', '.env.local')
if (fs.existsSync(localEnv)) {
  for (const line of fs.readFileSync(localEnv, 'utf8').split(/\r?\n/)) {
    const match = line.match(/^\s*([A-Z_][A-Z0-9_]*)\s*=\s*(.*)\s*$/)
    if (match && process.env[match[1]] === undefined) {
      process.env[match[1]] = match[2]
    }
  }
}

// Forkiva runs on XAMPP at port 8092 (not port 80). Start Apache and MySQL before running tests.
export default defineConfig({
  testDir: 'tests/e2e',
  timeout: 60_000,
  fullyParallel: false,
  workers: 1,
  reporter: [['list'], ['html', { open: 'never', outputFolder: 'tests/e2e/report' }]],
  use: {
    baseURL: process.env.FORKIVA_BASE_URL || 'http://localhost:8092',
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
    viewport: { width: 1366, height: 900 },
  },
  projects: [
    { name: 'setup', testMatch: /auth\.setup\.ts/ },
    {
      name: 'admin',
      testIgnore: /auth\.setup\.ts/,
      dependencies: ['setup'],
      use: { storageState: 'tests/e2e/.auth/admin.json' },
    },
  ],
})
