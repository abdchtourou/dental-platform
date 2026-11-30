import { expect, test, type Page, type Request } from '@playwright/test'
import { login, nav, USERS } from './helpers'
import {
  TINY_PDF,
  TINY_PNG,
  activate,
  adminToken,
  auth,
  defaultYear,
  deleteScratchDocuments,
  registerStudent,
  universityId,
  uploadDocument,
  type TestStudent,
} from './f3-support'

/**
 * F3 against the scratch backend, with real requests only:
 * - students register and upload a document through the student-app API; the admin reviews them
 *   (approve, reject with a reason, 409 on a second decision, expired document link, PDF download),
 *   support gets 403 and no menu item;
 * - wrong activation codes through the real activation API create attempts and fraud alerts
 *   (3 → repeated_failures, 5 → freeze), which the log shows and an auditor reviews (incl. the 409).
 * Every uploaded document is deleted from the scratch storage at the end. No traces or screenshots
 * (they would contain the documents and the signed links).
 */
test.describe.configure({ mode: 'serial' })
test.use({ trace: 'off', video: 'off', screenshot: 'off' })

const ar = (n: number) => new Intl.NumberFormat('ar-EG').format(n)
const UNIVERSITY = 'جامعة دمشق'
const RUN = Date.now().toString().slice(-8)
const DEVICE = `e2e-device-${RUN}`
const WRONG_CODE = 'E2E-NOT-A-REAL-CODE-0000'

let studentA: TestStudent
let studentB: TestStudent
let studentC: TestStudent
const requestIds: Record<'A' | 'B' | 'C' | 'seed', number> = { A: 0, B: 0, C: 0, seed: 0 }

const DETAIL = /\/api\/admin\/verifications\/\d+$/

/** Counts the audited detail requests (GET /admin/verifications/{id}) made by the page. */
function countDetailRequests(page: Page) {
  const seen: string[] = []
  page.on('request', (r: Request) => {
    if (r.method() === 'GET' && DETAIL.test(new URL(r.url()).pathname)) seen.push(r.url())
  })
  return seen
}

function review(page: Page) {
  return page.locator('section[aria-labelledby^="verification-"]')
}

test.beforeAll(async ({ request }) => {
  const token = await adminToken(request, USERS.super_admin)
  const uni = await universityId(request, token, UNIVERSITY)
  studentA = await registerStudent(request, uni, 'طالب اختبار أ', `a${RUN}`)
  studentB = await registerStudent(request, uni, 'طالب اختبار ب', `b${RUN}`)
  studentC = await registerStudent(request, uni, 'طالب اختبار ج', `c${RUN}`)
  const png = (name: string) => ({ name, mimeType: 'image/png', buffer: TINY_PNG })
  requestIds.A = await uploadDocument(request, studentA, png('a.png'))
  requestIds.B = await uploadDocument(request, studentB, png('b.png'))
  requestIds.C = await uploadDocument(request, studentC, {
    name: 'c.pdf',
    mimeType: 'application/pdf',
    buffer: TINY_PDF,
  })
  const queue = await (
    await request.get('/api/admin/verifications?status=pending', { headers: auth(token) })
  ).json()
  const ours = new Set([requestIds.A, requestIds.B, requestIds.C])
  requestIds.seed = (queue.data as { id: number }[]).find((r) => !ours.has(r.id))!.id
})

test.afterAll(() => deleteScratchDocuments())

test('queue: oldest first with the pending count; the detail is requested only on opening', async ({
  page,
}) => {
  const details = countDetailRequests(page)
  await login(page, 'super_admin')
  await expect(nav(page).getByRole('link', { name: /طلبات التوثيق/ })).toContainText(ar(4))
  await nav(page)
    .getByRole('link', { name: /طلبات التوثيق/ })
    .click()
  await expect(page.getByRole('heading', { level: 1, name: 'طلبات التوثيق' })).toBeVisible()
  await expect(page.getByTestId('pending-count')).toHaveText(`بانتظار المراجعة · ${ar(4)}`)

  // Oldest first: the seeded request (3 h old) is on top, then A, B, C.
  const queue = page.getByRole('region', { name: 'الطلبات بانتظار المراجعة' })
  const names = await queue.getByRole('link').allInnerTexts()
  expect(names[1]).toContain('طالب اختبار أ')
  expect(names[2]).toContain('طالب اختبار ب')
  expect(names[3]).toContain('طالب اختبار ج')

  // Nothing opened by itself: no audited request yet.
  await expect(page.getByText('اختر طلباً من القائمة لعرض الوثيقة ومراجعتها.')).toBeVisible()
  expect(details).toHaveLength(0)

  await queue.getByRole('link', { name: /طالب اختبار أ/ }).click()
  await expect(page).toHaveURL(new RegExp(`/verifications/${requestIds.A}$`))
  const panel = review(page)
  await expect(panel.getByRole('heading', { name: 'طالب اختبار أ' })).toBeVisible()
  await expect(panel).toContainText('بانتظار المراجعة')
  await expect(panel).toContainText(`E2E-a${RUN}`)
  await expect(panel).toContainText((await defaultYear(page.request)).name_ar)
  await expect(panel).toContainText('بطاقة جامعية')
  await expect(panel).toContainText(/رابط الوثيقة صالح لمدة/)

  // The signed link is a plain <img> (no API client fetch), loaded, never in the app URL.
  const img = panel.getByRole('img', { name: 'وثيقة طالب اختبار أ' })
  await expect(img).toBeVisible()
  const src = (await img.getAttribute('src'))!
  expect(src).toMatch(/\/api\/admin\/verifications\/\d+\/document\?.*signature=/)
  await expect(img).toHaveAttribute('referrerpolicy', 'no-referrer')
  await expect
    .poll(() => img.evaluate((el: HTMLImageElement) => el.complete && el.naturalWidth > 0))
    .toBe(true)
  expect(page.url()).not.toContain('signature')

  // Window focus, visibility changes and waiting don't re-request the audited detail.
  await page.evaluate(() => {
    window.dispatchEvent(new Event('focus'))
    document.dispatchEvent(new Event('visibilitychange'))
  })
  // Proving that nothing happens needs a pause: there is no event to wait for.
  // eslint-disable-next-line playwright/no-wait-for-timeout
  await page.waitForTimeout(1500)
  expect(details).toHaveLength(1)

  // Zoom in the lightbox.
  await panel.getByRole('button', { name: 'تكبير الوثيقة' }).click()
  const lightbox = page.getByRole('dialog', { name: 'وثيقة طالب اختبار أ' })
  await expect(lightbox.getByRole('img')).toBeVisible()
  await page.keyboard.press('Escape')
  await expect(lightbox).toBeHidden()

  // Approve (with confirmation) → the next pending request (the oldest one) opens.
  await panel.getByRole('button', { name: 'قبول وتوثيق' }).click()
  const confirm = page.getByRole('dialog', { name: 'قبول توثيق طالب اختبار أ' })
  await expect(confirm).toContainText('سيصبح الحساب موثّقاً')
  await confirm.getByRole('button', { name: 'قبول وتوثيق' }).click()
  await expect(page.getByText('وُثّق حساب طالب اختبار أ.')).toBeVisible()
  await expect(page).toHaveURL(new RegExp(`/verifications/${requestIds.seed}$`))
  await expect(page.getByTestId('pending-count')).toHaveText(`بانتظار المراجعة · ${ar(3)}`)
  await expect(nav(page).getByRole('link', { name: /طلبات التوثيق/ })).toContainText(ar(3))

  const token = await adminToken(page.request, USERS.super_admin)
  const me = await (
    await page.request.get(`/api/admin/verifications/${requestIds.A}`, { headers: auth(token) })
  ).json()
  expect(me.status).toBe('approved')
  expect(me.student.eligibility_status).toBe('verified')
})

test('reject: a reason is required (frame 42), then confirmed and sent', async ({ page }) => {
  await login(page, 'auditor')
  await page.goto(`/verifications/${requestIds.B}`)
  const panel = review(page)
  await expect(panel.getByRole('heading', { name: 'طالب اختبار ب' })).toBeVisible()

  await panel.getByRole('button', { name: 'رفض', exact: true }).click()
  await expect(panel.getByText('اختر سبب الرفض ليصل للطالب.')).toBeVisible()
  await expect(page.getByRole('dialog')).toBeHidden()

  await panel.getByLabel('سبب الرفض (مطلوب عند الرفض)').click()
  const options = page.getByRole('option')
  await expect(options).toHaveText([
    'الصورة غير واضحة',
    'الاسم لا يطابق الوثيقة',
    'الجامعة لا تطابق الوثيقة',
    'الوثيقة منتهية الصلاحية',
  ])
  await page.getByRole('option', { name: 'الاسم لا يطابق الوثيقة' }).click()
  await expect(panel.getByText('اختر سبب الرفض ليصل للطالب.')).toBeHidden()

  const sent: unknown[] = []
  page.on('request', (r) => {
    if (r.method() === 'POST' && r.url().endsWith('/decision')) sent.push(r.postDataJSON())
  })
  await panel.getByRole('button', { name: 'رفض', exact: true }).click()
  const confirm = page.getByRole('dialog', { name: 'رفض توثيق طالب اختبار ب' })
  await expect(confirm).toContainText('«الاسم لا يطابق الوثيقة»')
  await confirm.getByRole('button', { name: 'رفض الطلب' }).click()
  await expect(page.getByText('رُفض طلب طالب اختبار ب.')).toBeVisible()
  expect(sent).toEqual([{ decision: 'rejected', reason: 'name_mismatch' }])
  await expect(page).not.toHaveURL(new RegExp(`/verifications/${requestIds.B}$`))

  const status = await (
    await page.request.get('/api/app/v1/verification', { headers: auth(studentB.token) })
  ).json()
  expect(status.eligibility_status).toBe('rejected')
  expect(status.rejection_reason).toBe('name_mismatch')
})

test('PDF document: download link (new tab, noopener); 409 when another reviewer decided first', async ({
  page,
}) => {
  await login(page, 'super_admin')
  await page.goto(`/verifications/${requestIds.C}`)
  const panel = review(page)
  await expect(panel.getByRole('heading', { name: 'طالب اختبار ج' })).toBeVisible()

  // The API says it is a PDF (document.kind): no <img>, the download link straight away.
  await expect(panel.getByText('الوثيقة ملف PDF: تُنزَّل ولا تُعرض في الصفحة.')).toBeVisible()
  await expect(panel.locator('img')).toHaveCount(0)
  const download = panel.getByRole('link', { name: 'تنزيل الوثيقة' })
  await expect(download).toHaveAttribute('target', '_blank')
  await expect(download).toHaveAttribute('rel', 'noopener noreferrer')
  const href = (await download.getAttribute('href'))!
  const file = await page.request.get(href) // no token: the signature is the credential
  expect(file.status()).toBe(200)
  expect(file.headers()['content-disposition']).toContain('attachment')
  expect(file.headers()['cache-control']).toContain('no-store')

  // Meanwhile an auditor decides the same request.
  const auditor = await adminToken(page.request, USERS.auditor)
  const res = await page.request.post(`/api/admin/verifications/${requestIds.C}/decision`, {
    headers: auth(auditor),
    data: { decision: 'rejected', reason: 'image_unclear' },
  })
  expect(res.ok()).toBe(true)

  await panel.getByRole('button', { name: 'قبول وتوثيق' }).click()
  await page
    .getByRole('dialog', { name: 'قبول توثيق طالب اختبار ج' })
    .getByRole('button', { name: 'قبول وتوثيق' })
    .click()
  await expect(
    page.getByText('قرّر مراجع آخر هذا الطلب قبلك. انتقلنا إلى الطلب التالي.'),
  ).toBeVisible()
  await expect(page).toHaveURL(new RegExp(`/verifications/${requestIds.seed}$`))

  // The server kept the auditor's decision.
  const second = await page.request.post(`/api/admin/verifications/${requestIds.C}/decision`, {
    headers: auth(auditor),
    data: { decision: 'approved' },
  })
  expect(second.status()).toBe(409)
  expect((await second.json()).code).toBe('verification_already_decided')
})

test('expired document link: «طلب رابط جديد» requests the detail again; last decision empties the queue', async ({
  page,
}) => {
  const details = countDetailRequests(page)
  await login(page, 'super_admin')

  // The first answer is shown as if its link expired 3 s from now (the link itself is real).
  let first = true
  await page.route(DETAIL, async (route) => {
    if (!first) return route.fallback()
    first = false
    const response = await route.fetch()
    const body = await response.json()
    body.document.expires_at = new Date(Date.now() + 3000).toISOString()
    return route.fulfill({ response, json: body })
  })
  await page.goto(`/verifications/${requestIds.seed}`)
  const panel = review(page)
  const img = panel.getByRole('img', { name: /^وثيقة / })
  await expect(img).toBeVisible()
  const firstSrc = await img.getAttribute('src')
  await expect(panel.getByText('انتهت صلاحية رابط الوثيقة (٥ دقائق).')).toBeVisible({
    timeout: 8000,
  })
  await expect(panel.getByRole('button', { name: 'تكبير الوثيقة' })).toBeDisabled()
  expect(details).toHaveLength(1)

  await panel.getByRole('button', { name: 'طلب رابط جديد' }).click()
  await expect(panel.getByText(/رابط الوثيقة صالح لمدة/)).toBeVisible()
  expect(details).toHaveLength(2)
  await expect.poll(() => img.getAttribute('src')).not.toBe(firstSrc)
  await page.unroute(DETAIL)

  // Last pending request → approve → empty queue (frame 62) and no badge.
  await panel.getByRole('button', { name: 'قبول وتوثيق' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'قبول وتوثيق' }).click()
  await expect(page).toHaveURL(/\/verifications$/)
  await expect(page.getByText('لا طلبات بانتظار المراجعة. كل الطلاب الجدد موثّقون.')).toBeVisible()
  await expect(nav(page).getByRole('link', { name: /طلبات التوثيق/ })).not.toContainText(/[٠-٩]/)
})

test('support: no menu item, the page is forbidden and the API answers 403', async ({ page }) => {
  await login(page, 'support')
  await expect(nav(page).getByRole('link', { name: /طلبات التوثيق/ })).toHaveCount(0)
  await expect(nav(page).getByRole('link', { name: /سجل التفعيل/ })).toBeVisible()
  await page.goto(`/verifications/${requestIds.A}`)
  await expect(page).toHaveURL(/\/403/)

  const token = await adminToken(page.request, USERS.support)
  for (const path of ['/api/admin/verifications', `/api/admin/verifications/${requestIds.A}`]) {
    const res = await page.request.get(path, { headers: auth(token) })
    expect(res.status()).toBe(403)
  }
})

test('activation attempts through the real API: 3 failures alert, 5 freeze the device', async ({
  request,
}) => {
  // Student A is verified now (first test), so the activation service evaluates the code.
  for (let i = 1; i <= 5; i++) {
    const res = await activate(request, studentA, {
      serial: 'DM-000001',
      code: WRONG_CODE,
      device_id: DEVICE,
    })
    expect(res.status()).toBe(422)
    expect((await res.json()).code).toBe('CODE_INVALID')
  }
  const frozen = await activate(request, studentA, {
    serial: 'DM-000001',
    code: WRONG_CODE,
    device_id: DEVICE,
  })
  expect(frozen.status()).toBe(429)

  const token = await adminToken(request, USERS.auditor)
  const alerts = await (
    await request.get('/api/admin/fraud-alerts?status=open&page_size=50', { headers: auth(token) })
  ).json()
  // Only this student's alerts (the seed has open alerts of its own); `student` is structured since #13.
  const mine = (
    alerts.data as { type: string; student: { id: number } | null; device_id: string | null }[]
  ).filter((a) => a.student?.id === studentA.id)
  const types = mine.map((a) => a.type)
  expect(types).toContain('repeated_failures')
  expect(types.filter((t) => t === 'device_frozen')).toHaveLength(2) // the student and the device
  expect(mine.some((a) => a.device_id === DEVICE)).toBe(true)
})

test('activation log: filters, links to the card lookup, never a code', async ({ page }) => {
  await login(page, 'support')
  await nav(page)
    .getByRole('link', { name: /سجل التفعيل/ })
    .click()
  await expect(page.getByRole('heading', { level: 1, name: 'سجل التفعيل' })).toBeVisible()
  const table = page.getByRole('table', { name: 'محاولات تفعيل البطاقات، الأحدث أولاً' })

  // Newest first: the refused (frozen) attempt is on top.
  const firstRow = table.getByRole('row').nth(1)
  await expect(firstRow).toContainText('طالب اختبار أ')
  await expect(firstRow).toContainText('مجمَّد مؤقتاً بعد محاولات فاشلة')
  await expect(firstRow).toContainText('فشل')
  // This student's five wrong codes (the seed has CODE_INVALID rows of its own since backend fix #15).
  await expect(
    table.getByRole('row').filter({ hasText: 'طالب اختبار أ' }).filter({ hasText: 'رمز غير صحيح' }),
  ).toHaveCount(5)

  await page.getByRole('button', { name: 'الناجحة' }).click()
  await expect(page).toHaveURL(/result=success/)
  await expect(table).not.toContainText('طالب اختبار أ')
  await page.getByRole('button', { name: 'الفاشلة' }).click()
  await expect(page).toHaveURL(/result=failed/)
  await expect(firstRow).toContainText('طالب اختبار أ')

  // Device filter from the row.
  await firstRow.getByRole('button', { name: new RegExp(DEVICE) }).click()
  await expect(page).toHaveURL(new RegExp(`device=${DEVICE}`))
  await expect(table.getByRole('row')).toHaveCount(7) // header + 6 attempts of this device
  await expect(page.getByLabel('معرّف الجهاز')).toHaveValue(DEVICE)

  // Date range: an inverted range is refused client side, a valid one applies.
  await page.getByLabel('من تاريخ').fill('2030-01-02')
  await page.getByLabel('إلى تاريخ').fill('2030-01-01')
  await page.getByRole('button', { name: 'تطبيق' }).click()
  await expect(page.getByText('تاريخ النهاية يجب أن يكون بعد تاريخ البداية.')).toBeVisible()
  await page.getByLabel('إلى تاريخ').fill('2030-01-03')
  await page.getByRole('button', { name: 'تطبيق' }).click()
  await expect(page).toHaveURL(/from=2030-01-02/)
  await expect(page.getByText('لا محاولات تطابق التصفية.')).toBeVisible()
  await page.getByRole('button', { name: 'مسح التصفية' }).click()
  await expect(page).not.toHaveURL(/device=|from=/)

  // Serial search, then the link to the card lookup.
  await page.getByLabel('الرقم التسلسلي').fill('dm-1')
  await page.getByRole('button', { name: 'تطبيق' }).click()
  await expect(page).toHaveURL(/q=DM-000001/)
  await expect(firstRow).toContainText('DM-000001')
  await firstRow.getByRole('link', { name: 'DM-000001' }).click()
  await expect(page).toHaveURL(/\/cards\/lookup\?q=DM-000001/)

  // No code anywhere.
  await page.goBack()
  await expect(firstRow).toBeVisible()
  expect(await page.content()).not.toContain(WRONG_CODE)

  // Support reads the alerts but can't review them.
  await expect(page.getByRole('heading', { name: 'تنبيهات الاحتيال' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'تمت المراجعة' })).toHaveCount(0)
})

test('fraud alerts: review with a note, badge refresh, 409 alert_already_reviewed', async ({
  page,
}) => {
  const token = await adminToken(page.request, USERS.super_admin)
  const list = async () =>
    (await (
      await page.request.get('/api/admin/fraud-alerts?status=open&page_size=50', {
        headers: auth(token),
      })
    ).json()) as { data: { id: number; type: string }[]; open_count: number }
  const before = await list()
  const repeated = before.data.find((a) => a.type === 'repeated_failures')!
  const frozen = before.data.find((a) => a.type === 'device_frozen')!

  await login(page, 'auditor')
  await page.goto('/activation-log')
  const navLink = nav(page).getByRole('link', { name: /سجل التفعيل/ })
  await expect(navLink).toContainText(ar(before.open_count))
  await expect(
    page.getByRole('button', { name: new RegExp(`مفتوحة · ${ar(before.open_count)}`) }),
  ).toBeVisible()

  const card = page.getByTestId(`fraud-alert-${repeated.id}`)
  await expect(card).toContainText('محاولات فاشلة متكررة من طالب واحد')
  await expect(card).toContainText('بانتظار قرار')
  await expect(page.getByTestId(`fraud-alert-${frozen.id}`)).toContainText('جُمِّد الجهاز')

  const sent: unknown[] = []
  page.on('request', (r) => {
    if (r.method() === 'POST' && r.url().includes('/fraud-alerts/')) sent.push(r.postDataJSON())
  })
  await card.getByRole('button', { name: 'تمت المراجعة' }).click()
  const dialog = page.getByRole('dialog', { name: 'مراجعة التنبيه' })
  await dialog.getByLabel(/ملاحظة/).fill('تواصلنا مع الطالب: خطأ في الكتابة.')
  await dialog.getByRole('button', { name: 'تأكيد المراجعة' }).click()
  await expect(page.getByText('عُلِّم التنبيه «تمت مراجعته».')).toBeVisible()
  expect(sent).toEqual([{ note: 'تواصلنا مع الطالب: خطأ في الكتابة.' }])
  await expect(card).toBeHidden()
  await expect(navLink).toContainText(ar(before.open_count - 1))

  // Reviewed list shows who reviewed it.
  await page.getByRole('button', { name: 'تمت مراجعتها' }).click()
  await expect(page).toHaveURL(/alerts=reviewed/)
  await expect(card).toContainText('تمت المراجعة')
  await expect(card).toContainText('راجعه')
  await page.getByRole('button', { name: /^مفتوحة/ }).click()

  // 409: someone else reviews the alert while the dialog is open.
  const other = page.getByTestId(`fraud-alert-${frozen.id}`)
  await other.getByRole('button', { name: 'تمت المراجعة' }).click()
  const res = await page.request.post(`/api/admin/fraud-alerts/${frozen.id}/review`, {
    headers: auth(token),
    data: { note: null },
  })
  expect(res.ok()).toBe(true)
  await page
    .getByRole('dialog', { name: 'مراجعة التنبيه' })
    .getByRole('button', { name: 'تأكيد المراجعة' })
    .click()
  await expect(page.getByText('راجع مدير آخر هذا التنبيه قبلك.')).toBeVisible()
  await expect(other).toBeHidden()
  await expect(navLink).toContainText(ar(before.open_count - 2))

  const again = await page.request.post(`/api/admin/fraud-alerts/${frozen.id}/review`, {
    headers: auth(token),
    data: {},
  })
  expect(again.status()).toBe(409)
  expect((await again.json()).code).toBe('alert_already_reviewed')
})
