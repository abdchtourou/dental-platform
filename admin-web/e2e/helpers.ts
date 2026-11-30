import { expect, type Page } from '@playwright/test'

/** Seeded local-only accounts (dental-platform DatabaseSeeder). Test values, not real credentials. */
export const PASSWORD = process.env.E2E_ADMIN_PASSWORD ?? 'admin12345'
export const USERS = {
  super_admin: 'admin@dental.com',
  auditor: 'auditor@dental.com',
  support: 'support@dental.com',
} as const
export type SeedRole = keyof typeof USERS

export const SESSION_KEY = 'silah.admin.session'

export async function login(page: Page, role: SeedRole) {
  // Start from a signed-out tab (a second login in the same test switches user).
  await page.goto('/login')
  await page.evaluate((k) => sessionStorage.removeItem(k), SESSION_KEY)
  await page.goto('/login')
  await page.getByLabel('البريد الإلكتروني').fill(USERS[role])
  await page.getByLabel('كلمة المرور').fill(PASSWORD)
  await page.getByRole('button', { name: 'دخول' }).click()
  await expect(page).toHaveURL(/\/home$/)
  await expect(page.getByRole('heading', { level: 1, name: 'الرئيسية' })).toBeVisible()
}

export function nav(page: Page) {
  return page.getByRole('navigation', { name: 'القائمة الرئيسية' })
}
