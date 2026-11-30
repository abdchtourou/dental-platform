import { expect, test, type Page } from '@playwright/test'
import { login, nav, USERS } from './helpers'
import { adminToken, auth } from './f3-support'
import {
  createCourse,
  createOffice,
  createTier,
  createUniversity,
  deliveredBatch,
  ledger,
  prefixFor,
} from './f4-support'
import { scratchSql } from '../scripts/e2e-backend.mjs'

/**
 * F4 office finance against the scratch backend, real requests only: prepaid offices get delivery
 * entries from real batches; payments (Arabic digits, idempotent replay, duplicate receipt,
 * overpayment), adjustments in both directions, the overdue rule (ledger backdated by SQL on the
 * SCRATCH database only), support's read-only view and 403, and the prefilled adjustment from the
 * batch drawer after disabling a delivered prepaid batch.
 */
test.describe.configure({ mode: 'serial' })
test.use({ trace: 'off', video: 'off', screenshot: 'off' })

const ar = (n: number) => new Intl.NumberFormat('ar-EG').format(n)
const MINUS = '−'
const RUN = Date.now().toString().slice(-8)
const OFFICE = `مكتب الاختبار ${RUN}`
const LATE = `مكتب متأخر ${RUN}`
const PER_CARD = 90_000 // tier price 100,000 − commission 10,000

let officeId = 0
let lateOfficeId = 0
let lateBatch = { id: 0, code: '' }

function statement(page: Page) {
  return page.locator('section[aria-labelledby^="statement-"]')
}

test.beforeAll(async ({ request }) => {
  const token = await adminToken(request, USERS.super_admin)
  const uni = await createUniversity(request, token, `جامعة المالية ${RUN}`, prefixFor('F', RUN))
  await createCourse(request, token, uni.id, 'مداواة')
  const tier = await createTier(request, token, uni.id)
  officeId = (await createOffice(request, token, uni.id, OFFICE)).id
  lateOfficeId = (await createOffice(request, token, uni.id, LATE)).id
  await deliveredBatch(request, token, uni.id, tier.id, officeId, 5)
  lateBatch = await deliveredBatch(request, token, uni.id, tier.id, lateOfficeId, 5)
})

test('statement and a payment typed in Arabic digits, replayed with the same Idempotency-Key', async ({
  page,
}) => {
  await login(page, 'super_admin')
  await nav(page).getByRole('link', { name: 'المكاتب والموزّعون' }).click()
  await expect(page.getByRole('heading', { level: 1, name: 'المكاتب والموزّعون' })).toBeVisible()
  await page.getByRole('searchbox', { name: 'بحث باسم المكتب' }).fill(OFFICE)
  await page.getByRole('row', { name: new RegExp(OFFICE) }).click()
  await expect(page).toHaveURL(new RegExp(`/offices/${officeId}`))

  const s = statement(page)
  await expect(s.getByRole('heading', { name: `كشف حساب: ${OFFICE}` })).toBeVisible()
  await expect(s.getByTestId('balance-pill')).toHaveText(`مستحق ${ar(5 * PER_CARD)} ل.س`)
  await expect(s).toContainText('بيع مسبق')
  await expect(s).toContainText('لم يسدّد بعد')
  const rows = s.getByRole('table', { name: 'حركات الحساب، الأحدث أولاً' }).getByRole('row')
  await expect(rows.nth(1)).toContainText('استلام دفعة · B-')
  await expect(rows.nth(1)).toContainText(`${ar(5 * PER_CARD)} ل.س`)
  // Append-only: no edit or delete anywhere in the statement.
  await expect(s.getByRole('button', { name: /تعديل|حذف/ })).toHaveCount(0)

  // Required fields (frame 39).
  await s.getByRole('button', { name: 'تسجيل التحصيل' }).click()
  await expect(s.getByText('اكتب المبلغ بالأرقام.')).toBeVisible()
  await expect(s.getByText('اكتب رقم الإيصال.')).toBeVisible()

  await s.getByLabel('المبلغ (ل.س)').fill('١٠٠٬٠٠٠')
  await s.getByLabel('رقم الإيصال').fill(`r-${RUN}-1`)

  // The first answer is lost on the way back (the server did record it): the retry must reuse the
  // key so the server replays its answer instead of recording the cash twice.
  const keys: string[] = []
  const bodies: unknown[] = []
  let first = true
  await page.route(`**/api/admin/offices/${officeId}/payments`, async (route) => {
    keys.push(route.request().headers()['idempotency-key'] ?? '')
    bodies.push(route.request().postDataJSON())
    if (first) {
      first = false
      await route.fetch()
      return route.abort('failed')
    }
    return route.fallback()
  })
  await s.getByRole('button', { name: 'تسجيل التحصيل' }).click()
  await expect(s.getByRole('alert')).toContainText('تعذّر الاتصال')
  await s.getByRole('button', { name: 'تسجيل التحصيل' }).click()
  await expect(page.getByText(`سُجّل تحصيل ${ar(100_000)} ل.س من ${OFFICE}.`)).toBeVisible()
  await page.unroute(`**/api/admin/offices/${officeId}/payments`)

  expect(keys).toHaveLength(2)
  expect(keys[0]).toMatch(/^[0-9a-f-]{36}$/)
  expect(keys[1]).toBe(keys[0])
  expect(bodies[0]).toEqual({ amount: 100000, receipt_no: `R-${RUN}-1` })

  // Exactly one payment, stored as a negative integer with the normalized receipt.
  const token = await adminToken(page.request, USERS.super_admin)
  const l = await ledger(page.request, token, officeId)
  const payments = l.data.filter((e) => e.type === 'payment')
  expect(payments).toEqual([expect.objectContaining({ amount: -100000, receipt_no: `R-${RUN}-1` })])
  expect(l.office.balance).toBe(5 * PER_CARD - 100_000)

  await expect(rows.nth(1)).toContainText(`دفعة نقدية · R-${RUN}-1`)
  await expect(rows.nth(1)).toContainText(`${MINUS} ${ar(100_000)} ل.س`)
  await expect(rows.nth(1).locator('.text-success')).toBeVisible()
  await expect(rows.nth(1)).toContainText('اليوم')
  await expect(s.getByTestId('balance-pill')).toHaveText(`مستحق ${ar(350_000)} ل.س`)
  await expect(s).toContainText('آخر تسوية')
  await expect(s.getByRole('definition').filter({ hasText: 'اليوم' })).toBeVisible()
})

test('the same receipt again: 409 under the receipt field', async ({ page }) => {
  await login(page, 'auditor')
  await page.goto(`/offices/${officeId}`)
  const s = statement(page)
  await s.getByLabel('المبلغ (ل.س)').fill('1000')
  await s.getByLabel('رقم الإيصال').fill(`R-${RUN}-1`)
  await s.getByRole('button', { name: 'تسجيل التحصيل' }).click()
  await expect(s.getByText(/مسجّل مسبقاً كدفعة/)).toBeVisible()
  await expect(s.getByLabel('رقم الإيصال')).toHaveAttribute('aria-invalid', 'true')
  const token = await adminToken(page.request, USERS.auditor)
  expect(
    (await ledger(page.request, token, officeId)).data.filter((e) => e.type === 'payment'),
  ).toHaveLength(1)
})

test('overpayment: credit notice, credit pill and the «credit owed» filter', async ({ page }) => {
  await login(page, 'super_admin')
  await page.goto(`/offices/${officeId}`)
  const s = statement(page)
  await s.getByLabel('المبلغ (ل.س)').fill('400,000')
  await s.getByLabel('رقم الإيصال').fill(`R-${RUN}-2`)
  await s.getByRole('button', { name: 'تسجيل التحصيل' }).click()
  await expect(s.getByText('دفعة زائدة')).toBeVisible()
  await expect(s).toContainText(`للمكتب الآن رصيد ${ar(50_000)} ل.س لدينا`)
  await expect(s.getByTestId('balance-pill')).toHaveText(`رصيد للمكتب ${ar(50_000)} ل.س`)

  await page.getByRole('button', { name: 'لها رصيد لدينا' }).click()
  await expect(page).toHaveURL(/filter=credit_owed/)
  await expect(page.getByRole('row', { name: new RegExp(OFFICE) })).toContainText(
    `رصيد له ${ar(50_000)} ل.س`,
  )
  const token = await adminToken(page.request, USERS.super_admin)
  const res = await page.request.get('/api/admin/offices?credit_owed=1&page_size=100', {
    headers: auth(token),
  })
  const list = (await res.json()) as { data: { id: number; credit_owed: boolean }[] }
  expect(list.data.find((o) => o.id === officeId)?.credit_owed).toBe(true)
})

test('adjustments in both directions, each reviewed before posting', async ({ page }) => {
  await login(page, 'auditor')
  await page.goto(`/offices/${officeId}`)
  const s = statement(page)
  const token = await adminToken(page.request, USERS.auditor)
  const before = (await ledger(page.request, token, officeId)).meta.total

  // Increase what the office owes by 50,000 → balance 0.
  await s.getByRole('button', { name: 'تسوية يدوية' }).click()
  let dialog = page.getByRole('dialog', { name: `تسوية يدوية · ${OFFICE}` })
  await dialog.getByRole('button', { name: 'مراجعة' }).click()
  await expect(dialog.getByText('اختر نوع التسوية.')).toBeVisible()
  await expect(dialog.getByText('اكتب مبلغاً أكبر من صفر بالأرقام.')).toBeVisible()
  await expect(dialog.getByText('اكتب سبب التسوية.')).toBeVisible()
  await dialog.getByRole('radio', { name: 'زيادة ما على المكتب' }).click()
  await dialog.getByLabel('المبلغ (ل.س)').fill('٥٠٠٠٠')
  await dialog.getByLabel('السبب').fill('ردّ الدفعة الزائدة نقداً')
  await dialog.getByLabel(/المرجع/).fill('ref-1')
  await dialog.getByRole('button', { name: 'مراجعة' }).click()
  dialog = page.getByRole('dialog', { name: 'راجع التسوية قبل تسجيلها' })
  await expect(dialog.getByTestId('adjustment-signed')).toHaveText(`+ ${ar(50_000)} ل.س`)
  await expect(dialog).toContainText(`${ar(0)} ل.س`)
  // Nothing posted before the confirmation.
  expect((await ledger(page.request, token, officeId)).meta.total).toBe(before)
  await dialog.getByRole('button', { name: 'تسجيل التسوية' }).click()
  await expect(page.getByText(`سُجّلت التسوية (${ar(50_000)} ل.س).`)).toBeVisible()
  await expect(s.getByTestId('balance-pill')).toHaveText('لا مستحقات')

  // Decrease it by 20,000 → we owe the office 20,000.
  await s.getByRole('button', { name: 'تسوية يدوية' }).click()
  dialog = page.getByRole('dialog', { name: `تسوية يدوية · ${OFFICE}` })
  await dialog.getByRole('radio', { name: 'إنقاص ما على المكتب' }).click()
  await dialog.getByLabel('المبلغ (ل.س)').fill('20000')
  await dialog.getByLabel('السبب').fill('تعويض بطاقات تالفة')
  await dialog.getByRole('button', { name: 'مراجعة' }).click()
  dialog = page.getByRole('dialog', { name: 'راجع التسوية قبل تسجيلها' })
  await expect(dialog.getByTestId('adjustment-signed')).toHaveText(`${MINUS} ${ar(20_000)} ل.س`)
  await dialog.getByRole('button', { name: 'رجوع للتعديل' }).click()
  await expect(
    page.getByRole('dialog', { name: `تسوية يدوية · ${OFFICE}` }).getByLabel('السبب'),
  ).toHaveValue('تعويض بطاقات تالفة')
  await page.getByRole('dialog').getByRole('button', { name: 'مراجعة' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'تسجيل التسوية' }).click()
  await expect(s.getByTestId('balance-pill')).toHaveText(`رصيد للمكتب ${ar(20_000)} ل.س`)

  const l = await ledger(page.request, token, officeId)
  const adjustments = l.data.filter((e) => e.type === 'adjustment')
  expect(adjustments.map((e) => [e.amount, e.note, e.ref])).toEqual([
    [-20000, 'تعويض بطاقات تالفة', null],
    [50000, 'ردّ الدفعة الزائدة نقداً', 'ref-1'],
  ])
  expect(l.office.balance).toBe(-20_000)
})

test('overdue rule: entries backdated 40 days (scratch database) make the office overdue', async ({
  page,
}) => {
  const token = await adminToken(page.request, USERS.super_admin)
  expect((await ledger(page.request, token, lateOfficeId)).office.overdue).toBe(false)
  // SCRATCH database only (scratchSql refuses any database not ending with _e2e).
  const rows = scratchSql(
    'UPDATE ledger_entries SET created_at = DATE_SUB(NOW(), INTERVAL 40 DAY) WHERE office_id = ?',
    [lateOfficeId],
  )
  expect(rows).toBe(1)
  expect((await ledger(page.request, token, lateOfficeId)).office.overdue).toBe(true)

  await login(page, 'support')
  await page.goto('/offices')
  await page.getByRole('button', { name: 'متأخرة' }).click()
  await expect(page).toHaveURL(/filter=overdue/)
  const row = page.getByRole('row', { name: new RegExp(LATE) })
  await expect(row).toContainText('متأخر')
  await expect(page.getByRole('row', { name: new RegExp(OFFICE) })).toHaveCount(0)
  await row.click()
  const s = statement(page)
  await expect(s.getByTestId('balance-pill')).toContainText('متأخر')
  await expect(s).toContainText(/متأخر: عليه مستحقات ولم يسدّد منذ (٣٩|٤٠|٤١) يوماً/)
})

test('support reads the statement but can neither pay nor adjust (hidden UI, 403 from the API)', async ({
  page,
}) => {
  await login(page, 'support')
  await page.goto(`/offices/${officeId}`)
  const s = statement(page)
  await expect(s.getByRole('heading', { name: `كشف حساب: ${OFFICE}` })).toBeVisible()
  await expect(s.getByText('تسجيل تحصيل نقدي')).toHaveCount(0)
  await expect(s.getByRole('button', { name: 'تسوية يدوية' })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'إضافة مكتب' })).toHaveCount(0)

  const token = await adminToken(page.request, USERS.support)
  const pay = await page.request.post(`/api/admin/offices/${officeId}/payments`, {
    headers: { ...auth(token), 'Idempotency-Key': `support-${RUN}` },
    data: { amount: 1000, receipt_no: `S-${RUN}` },
  })
  expect(pay.status()).toBe(403)
  const adjust = await page.request.post(`/api/admin/offices/${officeId}/adjustments`, {
    headers: auth(token),
    data: { amount: 1000, reason: 'x' },
  })
  expect(adjust.status()).toBe(403)
})

test('disabling a delivered prepaid batch offers the prefilled adjustment; nothing is posted automatically', async ({
  page,
}) => {
  const token = await adminToken(page.request, USERS.super_admin)
  const before = (await ledger(page.request, token, lateOfficeId)).meta.total

  await login(page, 'super_admin')
  await page.goto(`/batches/${lateBatch.id}`)
  const drawer = page.getByRole('dialog', { name: /^الدفعة/ })
  await drawer.getByRole('button', { name: 'تعطيل الدفعة' }).click()
  await page
    .getByRole('dialog', { name: `تعطيل الدفعة ${lateBatch.code}` })
    .getByRole('button', { name: 'تعطيل نهائياً' })
    .click()
  await expect(drawer.getByText('معلومة للمالية')).toBeVisible()
  await expect(drawer).toContainText(`${MINUS} ${ar(5 * PER_CARD)} ل.س`)
  expect((await ledger(page.request, token, lateOfficeId)).meta.total).toBe(before)

  await drawer.getByRole('link', { name: 'فتح التسوية في كشف حساب المكتب' }).click()
  await expect(page).toHaveURL(new RegExp(`/offices/${lateOfficeId}\\?.*adjust=-${5 * PER_CARD}`))
  const form = page.getByRole('dialog', { name: `تسوية يدوية · ${LATE}` })
  await expect(form.getByRole('radio', { name: 'إنقاص ما على المكتب' })).toBeChecked()
  await expect(form.getByLabel('المبلغ (ل.س)')).toHaveValue(ar(5 * PER_CARD))
  await expect(form.getByLabel('السبب')).toHaveValue(
    `تعطيل الدفعة ${lateBatch.code}: ${ar(5)} بطاقة غير مفعّلة`,
  )
  await expect(form.getByLabel(/المرجع/)).toHaveValue(lateBatch.code)
  expect((await ledger(page.request, token, lateOfficeId)).meta.total).toBe(before)

  await form.getByRole('button', { name: 'مراجعة' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'تسجيل التسوية' }).click()
  await expect(page.getByText(`سُجّلت التسوية (${MINUS} ${ar(5 * PER_CARD)} ل.س).`)).toBeVisible()
  await expect(page).not.toHaveURL(/adjust=/)
  await expect(statement(page).getByTestId('balance-pill')).toHaveText('لا مستحقات')
  const l = await ledger(page.request, token, lateOfficeId)
  expect(l.meta.total).toBe(before + 1)
  expect(l.data[0]).toEqual(
    expect.objectContaining({ type: 'adjustment', amount: -5 * PER_CARD, ref: lateBatch.code }),
  )
})
