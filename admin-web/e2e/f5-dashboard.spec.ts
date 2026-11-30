import { expect, test, type APIRequestContext, type Page } from '@playwright/test'
import { login, nav, USERS } from './helpers'
import { TINY_PNG, adminToken, auth, registerStudent, uploadDocument } from './f3-support'
import { createUniversity, prefixFor } from './f4-support'
import { buildScenario, PER_CARD, SCENARIO_BATCH, type Scenario } from './f5-scenario'

/**
 * F5 Home dashboard against the scratch backend. The scratch database is shared with the other specs,
 * so the numbers are checked as differences: the dashboard is read before the scenario, the scenario
 * (e2e/f5-scenario.ts) adds known data, and the cards and pipeline must have moved by exactly that.
 * The page must also show the API's current values.
 */
test.describe.configure({ mode: 'serial' })
test.use({ trace: 'off', video: 'off', screenshot: 'off' })

const ar = (n: number) => new Intl.NumberFormat('ar-EG').format(n)

interface DashboardJson {
  stats: {
    activations_this_month: number
    owed_by_offices: number
    net_office_balance: number
    verified_students: number
    activation_rate: { rate: number; activated: number; delivered_cards: number }
  }
  needs_action: { key: string; count: number }[]
  cards_pipeline: { generated: number; printed: number; at_offices: number; activated: number }
}

let before: DashboardJson
let after: DashboardJson
let s: Scenario
let emptyUniversity = { id: 0, name: '' }

async function dashboard(request: APIRequestContext, query = ''): Promise<DashboardJson> {
  const token = await adminToken(request, USERS.super_admin)
  return (await (
    await request.get(`/api/admin/dashboard${query}`, { headers: auth(token) })
  ).json()) as DashboardJson
}

function count(d: DashboardJson, key: string) {
  return d.needs_action.find((i) => i.key === key)?.count ?? 0
}

async function openHome(page: Page, role: 'super_admin' | 'auditor' | 'support' = 'super_admin') {
  await login(page, role)
  await expect(page.getByTestId('stat-activations')).toBeVisible()
}

test.beforeAll(async ({ request }) => {
  before = await dashboard(request)
  s = await buildScenario(request)
  // One pending verification, so the item exists for the role checks.
  const token = await adminToken(request, USERS.super_admin)
  const pendingStudent = await registerStudent(
    request,
    s.universityId,
    `طالب ينتظر ${s.run}`,
    `w${s.run}`,
  )
  await uploadDocument(request, pendingStudent, {
    name: 'id.png',
    mimeType: 'image/png',
    buffer: TINY_PNG,
  })
  emptyUniversity = await createUniversity(
    request,
    token,
    `جامعة فارغة ${s.run}`,
    prefixFor('E', s.run),
  )
  after = await dashboard(request)
})

test('the four cards and the pipeline moved by exactly what the scenario created', async ({
  page,
}) => {
  const delivered = SCENARIO_BATCH
  expect(after.stats.activations_this_month - before.stats.activations_this_month).toBe(1)
  expect(after.stats.verified_students - before.stats.verified_students).toBe(1)
  expect(after.stats.owed_by_offices - before.stats.owed_by_offices).toBe(delivered * PER_CARD)
  expect(after.stats.net_office_balance - before.stats.net_office_balance).toBe(
    delivered * PER_CARD,
  )
  expect(
    after.stats.activation_rate.delivered_cards - before.stats.activation_rate.delivered_cards,
  ).toBe(delivered)
  expect(after.stats.activation_rate.activated - before.stats.activation_rate.activated).toBe(1)
  expect(after.cards_pipeline.at_offices - before.cards_pipeline.at_offices).toBe(delivered - 1)
  expect(after.cards_pipeline.activated - before.cards_pipeline.activated).toBe(1)
  expect(after.cards_pipeline.generated).toBe(before.cards_pipeline.generated)
  expect(after.cards_pipeline.printed).toBe(before.cards_pipeline.printed)
  expect(count(after, 'open_reports') - count(before, 'open_reports')).toBe(1)

  await openHome(page)
  await expect(page.getByTestId('stat-activations')).toContainText(
    ar(after.stats.activations_this_month),
  )
  await expect(page.getByTestId('stat-verified')).toContainText(ar(after.stats.verified_students))
  const rate = after.stats.activation_rate
  await expect(page.getByTestId('stat-rate')).toContainText(
    `${ar(rate.activated)} من ${ar(rate.delivered_cards)} بطاقة لدى المكاتب`,
  )
  await expect(page.getByTestId('stat-owed')).toContainText('الصافي بعد أرصدة المكاتب')
  for (const key of ['generated', 'printed', 'at_offices', 'activated'] as const) {
    await expect(page.getByTestId(`pipeline-${key}`)).toContainText(ar(after.cards_pipeline[key]))
  }
})

test('needs action: counts, targets, and only the buttons the role may use', async ({ page }) => {
  await openHome(page)
  // One row per open report (frame 01; the dashboard sends the first few, backend fix #26).
  const reports = page.getByTestId('needs-open_reports')
  await expect(reports).toHaveCount(count(after, 'open_reports'))
  const ours = reports.filter({ hasText: s.reportedPatient.name })
  await expect(ours).toContainText('بلاغ من مريض: الطالب لا يرد على الهاتف')
  // Verifications stay one counted row, with the API's Arabic label.
  const verifications = page.getByTestId('needs-pending_verifications')
  await expect(verifications).toContainText(
    `${ar(count(after, 'pending_verifications'))} طلبات توثيق بانتظار المراجعة`,
  )
  await expect(verifications.getByRole('link', { name: 'راجِع' })).toHaveAttribute(
    'href',
    '/verifications',
  )
  await ours.getByRole('link', { name: 'افتح البلاغ' }).click()
  await expect(page).toHaveURL(new RegExp(`/patients/${s.reportId}$`))
  await expect(page.getByRole('dialog')).toBeVisible()

  // Support sees the same dashboard, without the button to a page it can't open.
  await openHome(page, 'support')
  await expect(page.getByTestId('needs-pending_verifications')).toBeVisible()
  await expect(page.getByTestId('needs-pending_verifications').getByRole('link')).toHaveCount(0)
  await expect(
    page.getByTestId('needs-open_reports').first().getByRole('link', { name: 'افتح البلاغ' }),
  ).toBeVisible()
  await expect(page.getByTestId('stat-activations')).toContainText(
    ar(after.stats.activations_this_month),
  )
})

test('needs action: «لا شيء معلّق» when the list is empty', async ({ page }) => {
  await page.route('**/api/admin/dashboard*', async (route) => {
    const response = await route.fetch()
    const body = await response.json()
    body.needs_action = []
    return route.fulfill({ response, json: body })
  })
  await openHome(page)
  await expect(page.getByTestId('needs-empty')).toHaveText('لا شيء معلّق.')
  await page.unrouteAll({ behavior: 'ignoreErrors' })
})

test('journey: selector with k/7, completed state, next-step button to the right place', async ({
  page,
}) => {
  await openHome(page)
  const select = page.getByRole('combobox', { name: 'الجامعة' })
  await select.click()
  await page.getByRole('option', { name: `${s.universityName} (${ar(7)}/${ar(7)})` }).click()
  await expect(page).toHaveURL(new RegExp(`university_id=${s.universityId}`))
  await expect(page.getByText(`${s.universityName} تعمل بالكامل`, { exact: false })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'جاهزية الجامعات' })).toBeVisible()

  await select.click()
  await page.getByRole('option', { name: `${emptyUniversity.name} (${ar(0)}/${ar(7)})` }).click()
  await expect(page).toHaveURL(new RegExp(`university_id=${emptyUniversity.id}`))
  await expect(page.getByRole('heading', { name: 'جاهزية الجامعات' })).toHaveCount(0)
  await expect(page.getByText('الخطوة التالية: المقررات والمهام')).toBeVisible()
  await page.getByRole('link', { name: 'أضف أول مقرر' }).click()
  await expect(page).toHaveURL(new RegExp(`/universities/${emptyUniversity.id}/courses`))

  // Support: same journey, no next-step button (it can't manage the catalog).
  await openHome(page, 'support')
  await page.goto(`/home?university_id=${emptyUniversity.id}`)
  await expect(page.getByText('الخطوة التالية: المقررات والمهام')).toBeVisible()
  await expect(page.getByRole('link', { name: 'أضف أول مقرر' })).toHaveCount(0)
  await expect(nav(page).getByRole('link', { name: 'الرئيسية' })).toHaveAttribute(
    'aria-current',
    'page',
  )
})

test('freshness: acting elsewhere refreshes the dashboard without polling', async ({ page }) => {
  await openHome(page)
  const before = count(await dashboard(page.request), 'open_reports')
  await expect(page.getByTestId('needs-open_reports')).toHaveCount(before)
  // Close the scenario's report from the patients page (a mutation in this tab), then come back.
  await page.goto(`/patients/${s.reportId}`)
  await page.getByRole('dialog').getByRole('button', { name: 'إغلاق البلاغ' }).click()
  await page
    .getByRole('dialog', { name: 'إغلاق البلاغ' })
    .getByRole('button', { name: 'إغلاق البلاغ' })
    .click()
  await expect(page.getByText('أُغلق البلاغ.')).toBeVisible()
  await page.keyboard.press('Escape')
  await nav(page).getByRole('link', { name: 'الرئيسية' }).click()
  // The seed has an open report of its own, so one remains after closing the scenario's.
  expect(before).toBeGreaterThan(1)
  await expect(page.getByTestId('needs-open_reports')).toHaveCount(before - 1)
})
