import { readFile } from 'node:fs/promises'
import { expect, test, type APIRequestContext, type Page } from '@playwright/test'
import { login, nav, PASSWORD, USERS } from './helpers'

/**
 * F2 against the scratch backend (real requests): wizard → create (Idempotency-Key reused on retry) →
 * export → one-time CSV download (content checked, file deleted) → deliver → card lookup (incl. a real
 * activation) → disable (prepaid information) → large batch: four-eyes refusal, approval by an auditor.
 * Card codes read from the CSV stay in test memory: never printed, written or logged.
 * The scratch database is reset before every run (e2e/global-setup.ts); the dev database is never used.
 */
test.describe.configure({ mode: 'serial' })
// No traces here: a trace stores network bodies, and the export response contains card codes.
test.use({ trace: 'off', video: 'off', screenshot: 'off' })

const ar = (n: number) => new Intl.NumberFormat('ar-EG').format(n)
const UNIVERSITY = 'جامعة دمشق'
const STUDENT = { email: 'doctor.full@dental.com', password: 'student12345' }

let firstBatchId = 0
let firstCode = ''
let activationRow: { serial: string; code: string } | null = null

async function apiToken(request: APIRequestContext, email: string, password = PASSWORD) {
  const res = await request.post('/api/admin/login', {
    headers: { Accept: 'application/json' },
    data: { email, password },
  })
  expect(res.ok()).toBe(true)
  return ((await res.json()) as { token: string }).token
}

function headers(token: string, extra: Record<string, string> = {}) {
  return { Accept: 'application/json', Authorization: `Bearer ${token}`, ...extra }
}

function drawer(page: Page) {
  return page.getByRole('dialog', { name: /^الدفعة/ })
}

async function pickInWizard(page: Page, quantity: string) {
  await page.getByRole('button', { name: 'دفعة جديدة' }).click()
  const wizard = page.getByRole('dialog', { name: 'دفعة جديدة' })
  await expect(wizard.getByRole('button', { name: 'التالي' })).toBeDisabled()
  await wizard.getByLabel('الجامعة').click()
  await page.getByRole('option', { name: UNIVERSITY }).click()
  await wizard.getByLabel('الفئة').click()
  await page.getByRole('option').first().click()
  await wizard.getByRole('button', { name: 'التالي' }).click()
  await wizard.getByLabel('عدد البطاقات').fill(quantity)
  await wizard.getByRole('button', { name: 'التالي' }).click()
  return wizard
}

test('wizard: validation, preview, mandatory confirmation, create with a reused Idempotency-Key', async ({
  page,
}) => {
  await login(page, 'super_admin')
  await nav(page).getByRole('link', { name: 'الدفعات' }).click()
  await expect(page.getByRole('heading', { level: 1, name: 'الدفعات' })).toBeVisible()
  await expect(page.getByText('لا دفعات بعد.')).toBeVisible()

  await page.getByRole('button', { name: 'دفعة جديدة' }).click()
  const wizard = page.getByRole('dialog', { name: 'دفعة جديدة' })
  await expect(wizard.getByText('الخطوة ١ من ٣: الجامعة والفئة')).toBeVisible()
  await wizard.getByLabel('الجامعة').click()
  await page.getByRole('option', { name: UNIVERSITY }).click()
  await wizard.getByLabel('الفئة').click()
  await page.getByRole('option').first().click()
  await wizard.getByRole('button', { name: 'التالي' }).click()

  await wizard.getByLabel('عدد البطاقات').fill('0')
  await expect(wizard.getByText('أدخل عدداً من ١ إلى ١٠٬٠٠٠.')).toBeVisible()
  await expect(wizard.getByRole('button', { name: 'التالي' })).toBeDisabled()
  await wizard.getByLabel('عدد البطاقات').fill('٥')
  await wizard.getByRole('button', { name: 'التالي' }).click()

  const summary = wizard.getByLabel('ملخص الدفعة')
  await expect(summary).toContainText('DM-000001 → DM-000005')
  await expect(summary).toContainText(`${ar(5)} بطاقة`)
  await expect(summary).toContainText('٢٥٠٬٠٠٠ ل.س')
  await expect(wizard.getByText(/البادئة DM ستُقفل نهائياً/)).toBeVisible()
  const generate = wizard.getByRole('button', { name: 'توليد الدفعة' })
  await expect(generate).toBeDisabled()
  await wizard.getByRole('checkbox', { name: /راجعت الأرقام/ }).click()
  await expect(generate).toBeEnabled()

  // The first answer is lost on the way back (the server did create the batch): the retry must reuse
  // the same key so the server replays its answer instead of creating a second batch.
  const keys: string[] = []
  let first = true
  await page.route('**/api/admin/batches', async (route) => {
    if (route.request().method() !== 'POST') return route.fallback()
    keys.push(route.request().headers()['idempotency-key'] ?? '')
    if (first) {
      first = false
      await route.fetch()
      return route.abort('failed')
    }
    return route.fallback()
  })
  await generate.click()
  await expect(wizard.getByRole('alert')).toContainText('تعذّر الاتصال')
  await generate.click()
  await expect(wizard).toBeHidden()
  await page.unroute('**/api/admin/batches')

  expect(keys).toHaveLength(2)
  expect(keys[0]).toMatch(/^[0-9a-f-]{36}$/)
  expect(keys[1]).toBe(keys[0])

  await expect(page).toHaveURL(/\/batches\/\d+$/)
  firstBatchId = Number(new URL(page.url()).pathname.split('/').pop())
  await expect(drawer(page)).toContainText('مولّدة')
  firstCode = (await drawer(page).locator('[dir="ltr"]').first().innerText()).trim()
  expect(firstCode).toMatch(/^B-\d{4}$/)

  // Exactly one batch exists.
  const token = await apiToken(page.request, USERS.super_admin)
  const list = await (
    await page.request.get('/api/admin/batches', { headers: headers(token) })
  ).json()
  expect(list.meta.total).toBe(1)
})

test('export: explained before the click, one-time CSV link, then printed', async ({ page }) => {
  await login(page, 'super_admin')
  await page.goto(`/batches/${firstBatchId}`)
  const d = drawer(page)
  await expect(d.getByText('الخطوة ٢: تصدير ملف الطباعة')).toBeVisible()
  await expect(d.getByText(/الملف يُصدَّر مرة واحدة فقط ويتضمّن الرموز السرّية/)).toBeVisible()
  await d.getByRole('button', { name: 'تصدير وتعليمها «مطبوعة»' }).click()

  const link = d.getByRole('link', { name: 'تنزيل ملف CSV' })
  await expect(link).toBeVisible()
  await expect(d.getByText(/الرابط يعمل مرة واحدة فقط/)).toBeVisible()
  await expect(d.getByText(/عطّل الدفعة وأنشئ دفعة جديدة/)).toBeVisible()
  await expect(d).toContainText('مطبوعة')
  const href = (await link.getAttribute('href'))!
  expect(href).toContain('/api/admin/batches/')
  expect(href).toContain('signature=')

  const [download] = await Promise.all([page.waitForEvent('download'), link.click()])
  const file = await download.path()
  const csv = await readFile(file, 'utf8')
  await download.delete()

  const lines = csv.trim().split(/\r?\n/)
  expect(lines[0]).toBe('serial,activation_code,backup_code')
  expect(lines).toHaveLength(6)
  const rows = lines.slice(1).map((l) => l.split(','))
  expect(rows.map((r) => r[0])).toEqual([
    'DM-000001',
    'DM-000002',
    'DM-000003',
    'DM-000004',
    'DM-000005',
  ])
  for (const r of rows) {
    expect(r[1]).toMatch(/^[A-Z0-9]{24}$/)
    expect(r[2]).toMatch(/^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/)
  }
  activationRow = { serial: rows[0]![0]!, code: rows[0]![1]! }

  // One-time: the link is gone from the UI and the server refuses a second download.
  await expect(d.getByText('بدأ التنزيل. الرابط لا يعمل مرة ثانية.')).toBeVisible()
  await expect(link).toHaveCount(0)
  const again = await page.request.get(href, { headers: { Accept: 'application/json' } })
  expect(again.status()).toBe(410)
  expect((await again.json()).code).toBe('export_already_downloaded')
})

test('deliver to the university office, then the card is ready to activate', async ({ page }) => {
  await login(page, 'super_admin')
  await page.goto(`/batches/${firstBatchId}`)
  const d = drawer(page)
  await expect(d.getByText('الخطوة ٣: التسليم لمكتب')).toBeVisible()
  await expect(d.getByLabel('المكتب المستلم')).toContainText('أمانة')
  await d.getByRole('button', { name: 'تأكيد التسليم' }).click()
  await expect(d).toContainText('لدى المكتب')
  await expect(d.getByText(/أي طالب موثّق في جامعة دمشق يستطيع تفعيل بطاقة منها/)).toBeVisible()
  await expect(d).toContainText(`${ar(0)} من ${ar(5)}`)

  await page.goto('/cards/lookup?q=DM-000002')
  await expect(page.getByText('جاهزة للتفعيل')).toBeVisible()
  await expect(page.getByRole('link', { name: firstCode })).toBeVisible()
  await expect(page.getByRole('img', { name: /DM-000002/ })).toBeVisible()
})

test('card lookup: consumed after a real activation, not found, invalid format', async ({
  page,
}) => {
  // A verified student activates the first card with the code from the CSV (kept in memory only).
  const studentLogin = await page.request.post('/api/student/login', {
    headers: { Accept: 'application/json' },
    data: STUDENT,
  })
  expect(studentLogin.ok()).toBe(true)
  const studentToken = ((await studentLogin.json()) as { token: string }).token
  const activation = await page.request.post('/api/app/v1/activations', {
    headers: headers(studentToken),
    data: {
      serial: activationRow!.serial,
      code: activationRow!.code,
      method: 'qr',
      device_id: 'e2e-device-0001',
    },
  })
  // Only the error code is compared (the response never contains the card code).
  const body = (await activation.json()) as { code?: string }
  expect(body.code ?? 'activated').toBe('activated')
  activationRow = null

  await login(page, 'support')
  await page.goto('/cards/lookup')
  await page.getByLabel('الرقم التسلسلي').fill('dm1')
  await page.keyboard.press('Enter')
  await expect(page).toHaveURL(/q=DM-000001/)
  await expect(page.getByText('مستهلكة')).toBeVisible()
  await expect(page.getByText('مسح QR من التطبيق')).toBeVisible()
  // Nothing secret on the page.
  await expect(page.getByText('مخزَّن كبصمة (hash)، لا يُعرض')).toBeVisible()

  await page.getByLabel('الرقم التسلسلي').fill('ZZ')
  await page.getByRole('button', { name: 'بحث' }).click()
  await expect(page.getByRole('alert')).toContainText('الصيغة')
  await page.getByLabel('الرقم التسلسلي').fill('DM-999999')
  await page.getByRole('button', { name: 'بحث' }).click()
  await expect(page.getByText(/لا توجد بطاقة بهذا الرقم/)).toBeVisible()

  // The activation counter moved.
  await page.goto('/batches?filter=at_offices')
  await expect(page.getByRole('row', { name: new RegExp(firstCode) })).toContainText(
    `${ar(1)} من ${ar(5)}`,
  )
})

test('disable a delivered prepaid batch: confirmation, confirm: true, finance information', async ({
  page,
}) => {
  const token = await apiToken(page.request, USERS.super_admin)
  // Setup through the API: a prepaid office, a 3-card batch exported and delivered to it.
  const office = await (
    await page.request.post('/api/admin/universities/1/offices', {
      headers: headers(token),
      data: { name: 'مكتب بيع مسبق E2E', deal_type: 'prepaid' },
    })
  ).json()
  const batch = await (
    await page.request.post('/api/admin/batches', {
      headers: headers(token, { 'Idempotency-Key': `e2e-${Date.now()}` }),
      data: { university_id: 1, tier_id: 1, quantity: 3 },
    })
  ).json()
  const exported = await (
    await page.request.post(`/api/admin/batches/${batch.id}/export`, {
      headers: headers(token),
      data: { format: 'CSV' },
    })
  ).json()
  // Consume the one-time link without keeping the file (the content is never read here).
  expect((await page.request.get(exported.download_url)).status()).toBe(200)
  await page.request.post(`/api/admin/batches/${batch.id}/deliver`, {
    headers: headers(token),
    data: { office_id: office.id },
  })

  let disableBody: unknown = null
  page.on('request', (r) => {
    if (r.url().endsWith(`/batches/${batch.id}/disable`)) disableBody = r.postDataJSON()
  })

  await login(page, 'super_admin')
  await page.goto(`/batches/${batch.id}`)
  const d = drawer(page)
  await d.getByRole('button', { name: 'تعطيل الدفعة' }).click()
  const confirm = page.getByRole('dialog', { name: `تعطيل الدفعة ${batch.code}` })
  await expect(confirm).toContainText('لا يمكن التراجع عن التعطيل')
  await confirm.getByRole('button', { name: 'تعطيل نهائياً' }).click()
  await expect(confirm).toBeHidden()
  expect(disableBody).toEqual({ confirm: true })

  await expect(d).toContainText('معطّلة')
  await expect(d.getByText('معلومة للمالية')).toBeVisible()
  await expect(d).toContainText(`بطاقات غير مفعّلة: ${ar(3)}`)
  await expect(d).toContainText('مكتب بيع مسبق E2E')
  await expect(d).toContainText('١٣٥٬٠٠٠')
  await expect(d.getByRole('button', { name: 'تعطيل الدفعة' })).toHaveCount(0)
})

test('large batch: four-eyes refusal for the creator, approval by an auditor', async ({ page }) => {
  await login(page, 'super_admin')
  await page.goto('/batches')
  const wizard = await pickInWizard(page, '30')
  await expect(wizard.getByText(/دفعة كبيرة: تحتاج موافقة مدير آخر/)).toBeVisible()
  await wizard.getByRole('checkbox', { name: /راجعت الأرقام/ }).click()
  await wizard.getByRole('button', { name: 'توليد الدفعة' }).click()
  await expect(wizard).toBeHidden()
  await expect(page.getByText(/وهي بانتظار موافقة مدير آخر/)).toBeVisible()

  const d = drawer(page)
  await expect(d).toContainText('بانتظار الموافقة')
  await expect(d.getByText('أنشأتَ هذه الدفعة، لذلك يجب أن يوافق عليها مدير آخر.')).toBeVisible()
  await expect(d.getByRole('button', { name: 'الموافقة والتوليد' })).toBeDisabled()
  const batchId = Number(new URL(page.url()).pathname.split('/').pop())

  // The server enforces it too: the creator's approval is refused (403 self_approval_forbidden).
  const token = await apiToken(page.request, USERS.super_admin)
  const refused = await page.request.post(`/api/admin/batches/${batchId}/approve`, {
    headers: headers(token),
  })
  expect(refused.status()).toBe(403)
  expect((await refused.json()).code).toBe('self_approval_forbidden')

  await page.goto('/batches')
  await expect(page.getByRole('button', { name: /بانتظار الموافقة/ })).toBeVisible()

  // A second admin (auditor) approves; generation runs and the batch becomes «مولّدة».
  await login(page, 'auditor')
  await page.goto('/batches?filter=awaiting_approval')
  const row = page.getByRole('row', { name: /بانتظار الموافقة/ })
  await row.getByRole('button', { name: 'موافقة' }).click()
  const d2 = drawer(page)
  await d2.getByRole('button', { name: 'الموافقة والتوليد' }).click()
  await expect(d2).toContainText('مولّدة')
  // The auditor may not export: no export step, no export button.
  await expect(d2.getByRole('button', { name: /تصدير/ })).toHaveCount(0)
})

test('support sees batches read-only', async ({ page }) => {
  await login(page, 'support')
  await page.goto('/batches')
  await expect(page.getByRole('button', { name: 'دفعة جديدة' })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'تصدير للطبع' })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'موافقة' })).toHaveCount(0)
  await page
    .getByRole('row', { name: /مولّدة/ })
    .first()
    .click()
  await expect(drawer(page).getByRole('button', { name: /تصدير|تعطيل/ })).toHaveCount(0)
  await page.goto('/batches?new=1')
  await expect(page.getByRole('dialog', { name: 'دفعة جديدة' })).toHaveCount(0)
})

test('generating batch: auto-refresh and retry for the super admin (simulated)', async ({
  page,
}) => {
  await login(page, 'super_admin')
  let generating = true
  await page.route(`**/api/admin/batches/${firstBatchId}`, async (route) => {
    const res = await route.fetch()
    const body = await res.json()
    return route.fulfill({
      response: res,
      json: generating
        ? { ...body, stage: 'generating', next_action: 'wait_for_generation' }
        : body,
    })
  })
  await page.route(`**/api/admin/batches/${firstBatchId}/retry-generation`, async (route) => {
    generating = false
    const res = await page.request.get(`/api/admin/batches/${firstBatchId}`, {
      headers: {
        Accept: 'application/json',
        Authorization: route.request().headers()['authorization']!,
      },
    })
    return route.fulfill({ status: 200, json: await res.json() })
  })
  await page.goto(`/batches/${firstBatchId}`)
  const d = drawer(page)
  await expect(d.getByText(/جارٍ توليد البطاقات/)).toBeVisible()
  await d.getByRole('button', { name: 'إعادة محاولة التوليد' }).click()
  await expect(page.getByText('أُعيدت محاولة التوليد.')).toBeVisible()
  await page.unrouteAll({ behavior: 'ignoreErrors' })
})
