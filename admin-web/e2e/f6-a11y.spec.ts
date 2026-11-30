import AxeBuilder from '@axe-core/playwright'
import { expect, test, type Page } from '@playwright/test'
import { login } from './helpers'
import { appRoutes, type AppRoute } from './f6-routes'

/**
 * F6 accessibility sweep: axe-core (WCAG 2.0/2.1 A and AA rules, contrast included) on every route,
 * in the light and the dark theme, plus the open states that only exist in dialogs (wizard, confirm,
 * drawer). Zero serious or critical violations allowed, no console warning or error, and each page
 * has its own Arabic title.
 */
let routes: AppRoute[] = []

test.beforeAll(async ({ request }) => {
  routes = await appRoutes(request)
})

async function audit(page: Page, label: string): Promise<string[]> {
  // Measure settled colors: wait until no CSS transition or animation is running.
  await page.waitForFunction(() =>
    document.getAnimations().every((a) => a.playState !== 'running' || a.effect === null),
  )
  const result = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
    .analyze()
  return result.violations
    .filter((v) => v.impact === 'serious' || v.impact === 'critical')
    .map(
      (v) =>
        `${label}: ${v.id} (${v.impact}) × ${v.nodes.length}: ${v.nodes
          .slice(0, 3)
          .map((n) => `${n.target.join(' ')} ${n.any[0]?.message ?? ''}`)
          .join(', ')}`,
    )
}

for (const theme of ['light', 'dark'] as const) {
  test(`axe: every route in the ${theme} theme`, async ({ page }) => {
    test.setTimeout(240_000)
    // Reduced motion: axe measures the settled colors, not a nav item or a dialog halfway through its
    // fade (the reduce rule shortens every transition to ~0).
    await page.emulateMedia({ colorScheme: theme, reducedMotion: 'reduce' })
    const problems: string[] = []
    // No console warning or error on any page (Part 5).
    const console: string[] = []
    page.on('console', (m) => {
      if (m.type() === 'error' || m.type() === 'warning') console.push(`${m.type()}: ${m.text()}`)
    })
    page.on('pageerror', (e) => console.push(`pageerror: ${e.message}`))
    for (const route of routes.filter((r) => r.public)) {
      await page.goto(route.path)
      await expect(page.locator('html')).toHaveAttribute('data-theme', theme)
      await expect(page.locator('h1').first()).toBeVisible()
      problems.push(...(await audit(page, route.path)))
    }
    await login(page, 'super_admin')
    const titles = new Map<string, string>()
    for (const route of routes.filter((r) => !r.public)) {
      await page.goto(route.path)
      await expect(page.locator('html')).toHaveAttribute('data-theme', theme)
      await expect(page.locator('h1, [role="dialog"]').first()).toBeVisible()
      await expect(page.locator('[aria-busy="true"], [data-loading]')).toHaveCount(0)
      problems.push(...(await audit(page, route.path)))
      titles.set(route.name, await page.title())
    }
    // Dialog states.
    await page.goto('/batches')
    await page.getByRole('button', { name: 'دفعة جديدة' }).click()
    await expect(page.getByRole('dialog', { name: 'دفعة جديدة' })).toBeVisible()
    problems.push(...(await audit(page, 'wizard')))
    await page.keyboard.press('Escape')
    await page.goto('/universities')
    await page.getByRole('button', { name: 'إضافة جامعة' }).click()
    await page.getByRole('dialog').getByRole('button', { name: 'إضافة والمتابعة' }).click()
    problems.push(...(await audit(page, 'add-university errors')))

    expect(problems).toEqual([])
    expect(console).toEqual([])
    // A distinct Arabic title per page (list pages and their detail share one: same page).
    const listTitles = [
      'home',
      'universities',
      'batches',
      'card-lookup',
      'offices',
      'verifications',
      'students',
      'patients',
      'activation-log',
      'admins',
      'account',
    ].map((n) => titles.get(n))
    expect(new Set(listTitles).size).toBe(listTitles.length)
    for (const title of titles.values()) expect(title).toMatch(/[؀-ۿ]/)
  })
}
