import { expect, test } from '@playwright/test'
import { login } from './helpers'
import { appRoutes, type AppRoute } from './f6-routes'

/**
 * F6 responsive pass (PRD sections 3 and 7): every route at 1440, 1100, 860, 520 and 390 px.
 * - No page-level horizontal scrolling (wide tables scroll inside their own container).
 * - Below 860 px every visible control is at least 40 × 40 px.
 * - Layout rules: the sidebar becomes a top bar below 860 px (group titles and role chip hidden).
 */
const WIDTHS = [1440, 1100, 860, 520, 390]
let routes: AppRoute[] = []

test.beforeAll(async ({ request }) => {
  routes = await appRoutes(request)
})

for (const width of WIDTHS) {
  test(`every route at ${width} px: no page-level horizontal overflow`, async ({ page }) => {
    test.setTimeout(180_000)
    await page.setViewportSize({ width, height: 800 })
    await login(page, 'super_admin')
    const problems: string[] = []
    for (const route of routes) {
      await page.goto(route.path)
      await expect(page.locator('h1, [role="dialog"]').first()).toBeVisible()
      await expect(page.locator('[aria-busy="true"], [data-loading]')).toHaveCount(0)
      const result = await page.evaluate((w) => {
        const overflow = document.documentElement.scrollWidth - w
        const small =
          w < 860
            ? [
                ...document.querySelectorAll<HTMLElement>(
                  'a[href], button, select, input:not([type=checkbox]):not([type=radio]), [role=tab], [role=combobox]',
                ),
              ]
                .filter((e) => !e.classList.contains('sr-only'))
                .filter((e) => getComputedStyle(e).display !== 'inline')
                .filter((e) => {
                  const r = e.getBoundingClientRect()
                  return r.width > 0 && r.height > 0 && (r.width < 40 || r.height < 40)
                })
                .map(
                  (e) =>
                    `${(e.getAttribute('aria-label') ?? e.textContent ?? '').trim().slice(0, 30)}`,
                )
            : []
        return [
          ...(overflow > 0 ? [`page ${overflow}px too wide`] : []),
          ...(small.length ? [`small targets ${small.join(' | ')}`] : []),
        ]
      }, width)
      problems.push(...result.map((p) => `${route.path}: ${p}`))
    }
    expect(problems).toEqual([])
  })
}

test('below 860 px the sidebar is a scrolling top bar without group titles or role chip', async ({
  page,
}) => {
  await page.setViewportSize({ width: 800, height: 800 })
  await login(page, 'super_admin')
  const nav = page.getByRole('navigation', { name: 'القائمة الرئيسية' })
  const box = (await nav.boundingBox())!
  expect(box.y).toBe(0)
  expect(box.width).toBe(800)
  await expect(nav.getByText('الإعداد', { exact: true })).toBeHidden()
  await expect(nav.getByText(/الدور:/)).toBeHidden()
  expect(await nav.evaluate((n) => getComputedStyle(n).overflowX)).toBe('auto')
})

test('stat grids: four columns, two below 1100 px, one below 520 px', async ({ page }) => {
  await login(page, 'super_admin')
  const columns = async () =>
    page
      .getByTestId('stat-activations')
      .locator('xpath=..')
      .evaluate((g) => getComputedStyle(g).gridTemplateColumns.split(' ').length)
  for (const [width, expected] of [
    [1440, 4],
    [1000, 2],
    [500, 1],
  ] as const) {
    await page.setViewportSize({ width, height: 900 })
    await expect.poll(columns).toBe(expected)
  }
})

test('below 1100 px secondary table columns collapse (batches: tier and activations)', async ({
  page,
}) => {
  await login(page, 'super_admin')
  await page.goto('/batches')
  const header = page.getByRole('columnheader', { name: 'الفئة' })
  await expect(header).toBeVisible()
  await page.setViewportSize({ width: 1000, height: 900 })
  await expect(header).toBeHidden()
})
