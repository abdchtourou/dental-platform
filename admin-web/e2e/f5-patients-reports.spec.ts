import { expect, test, type Page } from '@playwright/test'
import { login, nav, USERS } from './helpers'
import { adminToken, auth } from './f3-support'
import { buildScenario, fileReport, type Scenario } from './f5-scenario'

/**
 * F5 patients and reports against the scratch backend, real requests only (e2e/f5-scenario.ts):
 * stats and table values, the 3/3 cancellation flag, the patient search kept out of the URL, report
 * actions WARN → HIDE_CARD (the student's card really hidden) and CLOSE with its 409, and the booking
 * staying unchanged and read-only. No traces or screenshots (patient data).
 */
test.describe.configure({ mode: 'serial' })
test.use({ trace: 'off', video: 'off', screenshot: 'off' })

const ar = (n: number) => new Intl.NumberFormat('ar-EG').format(n)
let s: Scenario

function drawer(page: Page) {
  return page.getByRole('dialog', { name: /^بلاغ:/ })
}

test.beforeAll(async ({ request }) => {
  s = await buildScenario(request)
})

test('stats and table values match the data; the 3/3 flag; the search stays out of the URL', async ({
  page,
}) => {
  await login(page, 'support')
  await nav(page)
    .getByRole('link', { name: /المرضى والبلاغات/ })
    .click()
  await expect(page.getByRole('heading', { level: 1, name: 'المرضى والبلاغات' })).toBeVisible()

  const token = await adminToken(page.request, USERS.support)
  const stats = await (
    await page.request.get('/api/admin/patients/stats', { headers: auth(token) })
  ).json()
  await expect(page.getByTestId('stat-registered')).toContainText(ar(stats.registered_patients))
  await expect(page.getByTestId('stat-active')).toContainText(ar(stats.active_bookings))
  await expect(page.getByTestId('stat-expired')).toContainText(ar(stats.expired_last_7_days))
  await expect(page.getByTestId('stat-reports')).toContainText(ar(stats.open_reports))
  expect(stats.active_bookings).toBeGreaterThanOrEqual(1) // the accepted booking of the scenario

  const search = page.getByRole('searchbox', { name: 'بحث' })
  await search.fill(s.cancellingPatient.name)
  const cancelling = page.getByRole('row', { name: new RegExp(s.cancellingPatient.name) })
  await expect(cancelling).toBeVisible()
  await expect(cancelling.getByTestId('cancellations')).toContainText(`${ar(3)}/${ar(3)}`)
  await expect(cancelling.getByTestId('cancellations')).toHaveClass(/text-error/)
  await expect(cancelling).toContainText('الحجز متوقف حتى أول الشهر')
  expect(page.url()).not.toContain(encodeURIComponent(s.cancellingPatient.name))
  expect(page.url()).not.toContain('q=')

  await search.fill(s.reportedPatient.name)
  const reported = page.getByRole('row', { name: new RegExp(s.reportedPatient.name) })
  for (const condition of s.conditionNames) await expect(reported).toContainText(condition)
  await expect(reported).toContainText('مقبول')
  await expect(reported.getByTestId('cancellations')).toContainText(`${ar(0)}/${ar(3)}`)

  // Bookings are read-only: nothing on the page cancels or edits one.
  await expect(page.getByRole('button', { name: /إلغاء الحجز|تعديل الحجز|حذف/ })).toHaveCount(0)
})

test('report: WARN keeps it open, HIDE_CARD hides the student card and closes it; booking unchanged', async ({
  page,
}) => {
  await login(page, 'support')
  await page.goto('/patients?reports=open')
  await page.getByTestId(`report-${s.reportId}`).click()
  await expect(page).toHaveURL(new RegExp(`/patients/${s.reportId}`))
  const d = drawer(page)
  await expect(d.getByRole('heading', { name: 'بلاغ: الطالب لا يرد على الهاتف' })).toBeVisible()
  await expect(d.getByTestId('report-status')).toHaveText('مفتوح')
  await expect(d).toContainText(s.reportedPatient.name)
  await expect(d).toContainText('قبل الحجز ولم يرد الطالب على ٣ اتصالات.')
  await expect(d.getByTestId('report-booking')).toContainText('مقبول')
  await expect(d.getByTestId('report-card')).toHaveText('ظاهر للمرضى')
  await expect(d.getByRole('link', { name: s.student.name })).toHaveAttribute(
    'href',
    `/students/${s.student.id}`,
  )
  await expect(d).not.toContainText(/إشعار|يُبلَّغ/) // nothing about notifications

  await d.getByRole('button', { name: 'إنذار الطالب' }).click()
  await page
    .getByRole('dialog', { name: `إنذار ${s.student.name}` })
    .getByRole('button', { name: 'إنذار الطالب' })
    .click()
  await expect(page.getByText('سُجّل الإنذار.')).toBeVisible()
  await expect(d.getByTestId('report-status')).toHaveText('مفتوح')
  await expect(d.getByTestId('report-history')).toContainText('إنذار · Support Agent')

  await d.getByRole('button', { name: 'إيقاف ظهور كارته' }).click()
  await page
    .getByRole('dialog', { name: `إيقاف ظهور كارت ${s.student.name}` })
    .getByRole('button', { name: 'إيقاف ظهور الكارت' })
    .click()
  await expect(page.getByText('أُخفي كارت الطالب وأُغلق البلاغ.')).toBeVisible()
  await expect(d.getByTestId('report-status')).toHaveText('مغلق')
  await expect(d.getByTestId('report-card')).toHaveText('مخفي عن المرضى')
  await expect(d.getByRole('button', { name: /إنذار|إيقاف|إغلاق البلاغ/ })).toHaveCount(0)

  // The student's card really changed (student profile), the booking did not.
  const token = await adminToken(page.request, USERS.support)
  const student = await (
    await page.request.get(`/api/admin/students/${s.student.id}`, { headers: auth(token) })
  ).json()
  expect(student.card_visibility).toBe(false)
  const report = await (
    await page.request.get(`/api/admin/reports/${s.reportId}`, { headers: auth(token) })
  ).json()
  expect(report.booking).toEqual(expect.objectContaining({ id: s.bookingId, status: 'accepted' }))
  const patientView = await (
    await page.request.get(`/api/app/v1/patient/bookings/${s.bookingId}`, {
      headers: auth(s.reportedPatient.token),
    })
  ).json()
  expect(patientView.status).toBe('accepted')

  await d.getByRole('link', { name: s.student.name }).click()
  await expect(page).toHaveURL(new RegExp(`/students/${s.student.id}$`))
  await expect(page.getByTestId('card-visibility')).toHaveText('مخفي عن المرضى')
})

test('CLOSE on a report closed meanwhile: 409 report_closed explained, no more actions', async ({
  page,
}) => {
  // The patient files a second report on the same booking (the first one is closed).
  const second = await fileReport(
    page.request,
    s.reportedPatient,
    s.bookingId,
    'ما زال الطالب لا يرد.',
  )
  await login(page, 'auditor')
  await page.goto(`/patients/${second}`)
  const d = drawer(page)
  await expect(d.getByTestId('report-status')).toHaveText('مفتوح')
  await d.getByRole('button', { name: 'إغلاق البلاغ' }).click()

  const token = await adminToken(page.request, USERS.super_admin)
  const res = await page.request.post(`/api/admin/reports/${second}/actions`, {
    headers: auth(token),
    data: { action: 'CLOSE' },
  })
  expect(res.ok()).toBe(true)

  await page
    .getByRole('dialog', { name: 'إغلاق البلاغ' })
    .getByRole('button', { name: 'إغلاق البلاغ' })
    .click()
  await expect(page.getByText(/أُغلق هذا البلاغ من قبل/)).toBeVisible()
  await expect(d.getByTestId('report-status')).toHaveText('مغلق')
  await expect(d.getByRole('button', { name: /إنذار|إيقاف|إغلاق البلاغ/ })).toHaveCount(0)
  await expect(d.getByTestId('report-history')).toContainText('إغلاق · Super Admin')

  const again = await page.request.post(`/api/admin/reports/${second}/actions`, {
    headers: auth(token),
    data: { action: 'WARN' },
  })
  expect(again.status()).toBe(409)
  expect((await again.json()).code).toBe('report_closed')
})
