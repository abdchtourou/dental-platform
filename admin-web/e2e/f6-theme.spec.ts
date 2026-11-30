import { expect, test } from '@playwright/test'
import { login } from './helpers'

/**
 * Dark theme (F6): the system preference on the first visit, the sidebar toggle, the choice kept in
 * localStorage (and only the theme: the session token stays in sessionStorage), applied before the
 * first paint, and `color-scheme` set for native controls.
 */
test('first visit follows the system preference, before the app script runs', async ({ page }) => {
  await page.emulateMedia({ colorScheme: 'dark' })
  // Record the theme at the moment the DOM is parsed, before any module script executed.
  await page.addInitScript(() => {
    document.addEventListener('DOMContentLoaded', () => {
      ;(window as unknown as { __themeAtParse: string | null }).__themeAtParse =
        document.documentElement.getAttribute('data-theme')
    })
  })
  await page.goto('/login')
  expect(
    await page.evaluate(() => (window as unknown as { __themeAtParse: string }).__themeAtParse),
  ).toBe('dark')
  expect(await page.evaluate(() => getComputedStyle(document.documentElement).colorScheme)).toBe(
    'dark',
  )
  // The page background is the dark paper token.
  expect(
    await page.evaluate(() => getComputedStyle(document.documentElement).backgroundColor),
  ).toBe('rgb(11, 22, 33)')
})

test('the sidebar toggle switches, persists across reloads, and wins over the system', async ({
  page,
}) => {
  await page.emulateMedia({ colorScheme: 'light' })
  await login(page, 'super_admin')
  const html = page.locator('html')
  await expect(html).toHaveAttribute('data-theme', 'light')
  const toggle = page.getByRole('button', { name: 'تبديل الوضع الليلي' })
  await expect(toggle).toHaveAttribute('aria-pressed', 'false')
  await toggle.click()
  await expect(html).toHaveAttribute('data-theme', 'dark')
  await expect(toggle).toHaveAttribute('aria-pressed', 'true')
  expect(await page.evaluate(() => localStorage.getItem('silah.theme'))).toBe('dark')
  // Only the theme is in localStorage; the token is never there.
  expect(await page.evaluate(() => Object.keys(localStorage))).toEqual(['silah.theme'])

  await page.reload()
  await expect(html).toHaveAttribute('data-theme', 'dark')
  await page.getByRole('button', { name: 'تبديل الوضع الليلي' }).click()
  await expect(html).toHaveAttribute('data-theme', 'light')
  await page.emulateMedia({ colorScheme: 'dark' })
  await page.reload()
  await expect(html).toHaveAttribute('data-theme', 'light')
  await page.evaluate(() => localStorage.removeItem('silah.theme'))
})
