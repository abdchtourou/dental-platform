import process from 'node:process'
import { defineConfig, devices } from '@playwright/test'

/**
 * End-to-end tests against the real backend code, but on a SCRATCH database
 * (scripts/e2e-backend.mjs): the dev database and the dev backend's files are never touched.
 *
 * - globalSetup resets the scratch database (migrate:fresh --seed on dental_platform_e2e only).
 * - webServer 1: the scratch backend on :8001 (own storage folder, sync queue, small large-batch threshold).
 * - webServer 2: a dedicated Vite dev server on :5174 whose /api proxy points to :8001
 *   (so a dev server you may have on :5173 keeps talking to your own backend).
 * Tests run serially: they share one database and the login throttle.
 */
const E2E_API_PORT = process.env.E2E_API_PORT ?? '8001'
const E2E_WEB_PORT = process.env.E2E_WEB_PORT ?? '5174'

const browserUse = {
  ...devices['Desktop Chrome'],
  viewport: { width: 1440, height: 900 },
  // E2E_CHANNEL=chrome uses the installed Google Chrome instead of Playwright's Chromium.
  ...(process.env.E2E_CHANNEL ? { channel: process.env.E2E_CHANNEL } : {}),
}

export default defineConfig({
  testDir: './e2e',
  globalSetup: './e2e/global-setup.ts',
  globalTeardown: './e2e/global-teardown.ts',
  timeout: 60_000,
  expect: { timeout: 10_000 },
  forbidOnly: !!process.env.CI,
  retries: 0,
  workers: 1,
  fullyParallel: false,
  reporter: [['list'], ['html', { open: 'never', outputFolder: 'playwright-report' }]],
  outputDir: 'test-results',
  use: {
    baseURL: `http://localhost:${E2E_WEB_PORT}`,
    locale: 'ar',
    timezoneId: 'Asia/Damascus',
    viewport: { width: 1440, height: 900 },
    trace: 'retain-on-failure',
    headless: true,
    acceptDownloads: true,
  },
  projects: [
    {
      name: 'chromium',
      testIgnore: /f[67]-.*\.spec\.ts/,
      use: browserUse,
    },
    {
      // F6 / F7 tests run after every earlier phase: they create data (task photos, a new academic
      // year) that the earlier tests don't expect (e.g. F2 starts from an empty batch list), and F6
      // sweeps every route.
      name: 'chromium-f6',
      testMatch: /f[67]-.*\.spec\.ts/,
      dependencies: ['chromium'],
      use: browserUse,
    },
  ],
  webServer: [
    {
      command: 'node scripts/e2e-backend.mjs serve',
      url: `http://127.0.0.1:${E2E_API_PORT}/up`,
      reuseExistingServer: false,
      timeout: 60_000,
      stdout: 'ignore',
      stderr: 'pipe',
    },
    {
      command: `npx vite --port ${E2E_WEB_PORT} --strictPort --bypass-lock`, // a dev server on :5173 may be running
      url: `http://localhost:${E2E_WEB_PORT}`,
      reuseExistingServer: false,
      timeout: 120_000,
      env: { VITE_DEV_API_PROXY_TARGET: `http://127.0.0.1:${E2E_API_PORT}` },
    },
  ],
})
