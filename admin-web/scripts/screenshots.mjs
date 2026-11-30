#!/usr/bin/env node
/**
 * Captures the app at 1440 px for the visual comparison with the Figma frames
 * (docs/screenshots/<phase>/app-*.png). Needs `npm run dev` and the seeded backend running.
 * Usage: node scripts/screenshots.mjs F1   (E2E_CHANNEL=chrome to use the installed Chrome)
 */
import { chromium } from '@playwright/test'
import { mkdirSync, rmSync } from 'node:fs'
import { resolve } from 'node:path'
import { scratchSql } from './e2e-backend.mjs'

const phase = process.argv[2] ?? 'F0'
const out = `docs/screenshots/${phase}`
mkdirSync(out, { recursive: true })
const base = process.env.SCREENSHOT_BASE ?? 'http://localhost:5173'

const browser = await chromium.launch(
  process.env.E2E_CHANNEL ? { channel: process.env.E2E_CHANNEL } : {},
)
const page = await browser.newPage({
  viewport: { width: 1440, height: 900 },
  locale: 'ar',
  timezoneId: 'Asia/Damascus',
})
const settle = (ms = 500) => page.waitForTimeout(ms)
/** The year used for test data: the last active year of the public list (never a hard-coded code). */
let cachedYear
async function yearCode() {
  if (!cachedYear) {
    const res = await fetch(`${base}/api/app/v1/academic-years`, {
      headers: { Accept: 'application/json' },
    })
    const years = (await res.json()).data
    cachedYear = years[years.length - 1].code
  }
  return cachedYear
}
const shot = async (name, opts = {}) => {
  await settle()
  await page.screenshot({ path: `${out}/app-${name}.png`, ...opts })
}

async function login() {
  await page.goto(`${base}/login`)
  await page.getByLabel('البريد الإلكتروني').fill('admin@dental.com')
  await page.getByLabel('كلمة المرور').fill(process.env.E2E_ADMIN_PASSWORD ?? 'admin12345')
  await page.getByRole('button', { name: 'دخول' }).click()
  await page.waitForURL(/\/home$/)
}

async function f0() {
  await page.goto(`${base}/login`)
  await shot('login')
  await login()
  await shot('home-shell')
  await page.goto(`${base}/_ui`)
  await shot('gallery-full', { fullPage: true })
  await page.getByRole('button', { name: 'إضافة جامعة' }).click()
  await shot('modal')
  await page.keyboard.press('Escape')
  await page.evaluate(() => window.scrollTo(0, 0))
  await page.getByRole('row', { name: /B-1045/ }).click()
  await shot('drawer')
  await page.keyboard.press('Escape')
  await page.getByRole('button', { name: 'دفعة جديدة' }).click()
  await shot('wizard')
  await page.keyboard.press('Escape')
  await page.setViewportSize({ width: 800, height: 900 })
  await page.goto(`${base}/_ui`)
  await shot('narrow-800')
  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto(`${base}/403`)
  await shot('forbidden')
}

/** F1: universities. UNIVERSITY_ID = a set-up university, EMPTY_ID = one without courses. */
async function f1() {
  await login()
  const id = process.env.UNIVERSITY_ID ?? '1'
  const empty = process.env.EMPTY_ID
  await page.goto(`${base}/universities`)
  await shot('03-universities')
  await page.getByRole('button', { name: 'إضافة جامعة' }).click()
  await shot('11-add-university')
  await page.getByRole('dialog').getByLabel('اسم الجامعة').fill('جامعة حماة')
  await page.getByRole('dialog').getByLabel('المدينة').fill('حماة')
  await page
    .getByRole('dialog')
    .getByLabel(/البادئة/)
    .fill('H')
  await page.getByRole('button', { name: 'إضافة والمتابعة' }).click()
  await shot('12-add-university-prefix-error')
  await page.keyboard.press('Escape')

  for (const [tab, name] of [
    ['courses', '04-university-courses'],
    ['tiers', '05-university-tiers'],
    ['batches', '06-university-batches'],
    ['settings', '07-university-settings'],
  ]) {
    await page.goto(`${base}/universities/${id}/${tab}`)
    await shot(name)
  }
  await page.goto(`${base}/universities/${id}/courses`)
  await page.getByRole('button', { name: 'مقرر جديد' }).click()
  await shot('13-new-course')
  await page.keyboard.press('Escape')
  await page.getByRole('button', { name: 'تعديل المهام' }).click()
  await shot('14-edit-course-tasks')
  await page.keyboard.press('Escape')
  await page.goto(`${base}/universities/${id}/tiers`)
  await page.getByRole('button', { name: 'فئة جديدة' }).click()
  await shot('15-new-tier')
  await page.keyboard.press('Escape')
  await page.goto(`${base}/universities/${id}/settings`)
  await page.getByRole('button', { name: 'إضافة مكتب' }).click()
  await shot('16-add-office')
  await page.keyboard.press('Escape')

  if (empty) {
    for (const [tab, name] of [
      ['courses', '08-new-university-no-courses'],
      ['tiers', '09-new-university-no-tiers'],
      ['batches', '10-new-university-no-batches'],
    ]) {
      await page.goto(`${base}/universities/${empty}/${tab}`)
      await shot(name)
    }
  }
  if (process.env.MID_ID) {
    await page.goto(`${base}/universities/${process.env.MID_ID}/courses`)
    await shot('31-new-university-mid-journey')
  }
}

/**
 * F2: batches and cards. Creates its data through the API, so it only runs against the scratch backend:
 * SCREENSHOT_BASE=http://localhost:5174 SCRATCH=1 (see scripts/e2e-backend.mjs). No CSV is downloaded.
 */
async function f2() {
  if (process.env.SCRATCH !== '1')
    throw new Error('F2 screenshots create data: run them against the scratch backend (SCRATCH=1).')
  const req = page.request
  const json = { Accept: 'application/json' }
  const tok = (
    await (
      await req.post(`${base}/api/admin/login`, {
        headers: json,
        data: { email: 'admin@dental.com', password: 'admin12345' },
      })
    ).json()
  ).token
  const H = (extra = {}) => ({ ...json, Authorization: `Bearer ${tok}`, ...extra })
  const post = async (path, data, extra) =>
    (await req.post(`${base}/api${path}`, { headers: H(extra), data })).json()
  let n = 0
  const batch = (quantity, university_id = 1, tier_id = 1) =>
    post(
      '/admin/batches',
      { university_id, tier_id, quantity },
      { 'Idempotency-Key': `shot-${Date.now()}-${n++}` },
    )

  // Damascus (seed): delivered, printed, generated, disabled, pending.
  const delivered = await batch(1000)
  await post(`/admin/batches/${delivered.id}/export`, { format: 'CSV' })
  await post(`/admin/batches/${delivered.id}/deliver`, { office_id: 1 })
  const printed = await batch(1500)
  await post(`/admin/batches/${printed.id}/export`, { format: 'CSV' })
  const disabled = await batch(750)
  await post(`/admin/batches/${disabled.id}/export`, { format: 'CSV' })
  await post(`/admin/batches/${disabled.id}/deliver`, { office_id: 1 })
  await post(`/admin/batches/${disabled.id}/disable`, { confirm: true })
  const generated = await batch(500)
  const pending = await batch(2000)
  // A university with a tier but no office, and its printed batch (frame 30).
  const spu = await post('/admin/universities', {
    name: 'الجامعة السورية الخاصة',
    city: 'دمشق',
    prefix: 'SPU',
  })
  await post(`/admin/universities/${spu.id}/courses`, {
    name: 'طب الأسنان التحفظي',
    academic_year: await yearCode(),
    tasks: [{ task_name: 'سحب عصب', patients_per_task: 4 }],
  })
  const spuTier = await post(`/admin/universities/${spu.id}/tiers`, {
    name: 'اشتراك ٣ مواد',
    course_count: 1,
    price: 750000,
    office_commission: 75000,
    validity_days: 180,
  })
  const noOffice = await batch(1000, spu.id, spuTier.id)
  await post(`/admin/batches/${noOffice.id}/export`, { format: 'CSV' })
  // A university without any batch, for the prefix-lock warning (frame 29).
  const fresh = await post('/admin/universities', {
    name: 'جامعة حماة',
    city: 'حماة',
    prefix: 'HMA',
  })
  await post(`/admin/universities/${fresh.id}/courses`, {
    name: 'مداواة',
    academic_year: await yearCode(),
    tasks: [{ task_name: 'حشوة', patients_per_task: 3 }],
  })
  await post(`/admin/universities/${fresh.id}/tiers`, {
    name: 'اشتراك مقرر واحد',
    course_count: 1,
    price: 300000,
    office_commission: 30000,
    validity_days: 180,
  })

  await login()
  for (const [q, name] of [
    ['', '17-batches-all'],
    ['?filter=awaiting_print', '18-batches-awaiting-print'],
    ['?filter=awaiting_delivery', '19-batches-awaiting-delivery'],
    ['?filter=at_offices', '20-batches-at-offices'],
  ]) {
    await page.goto(`${base}/batches${q}`)
    await shot(name)
  }

  await page.goto(`${base}/batches?new=1`)
  const wizard = page.getByRole('dialog', { name: 'دفعة جديدة' })
  await wizard.getByLabel('الجامعة').click()
  await page.getByRole('option', { name: 'جامعة دمشق' }).click()
  await wizard.getByLabel('الفئة').click()
  await page.getByRole('option').first().click()
  await shot('21-wizard-university-tier')
  await wizard.getByRole('button', { name: 'التالي' }).click()
  await wizard.getByLabel('عدد البطاقات').fill('1000')
  await shot('22-wizard-quantity')
  await wizard.getByRole('button', { name: 'التالي' }).click()
  await wizard.getByLabel('ملخص الدفعة').waitFor()
  await shot('23-wizard-review')
  await wizard.getByRole('checkbox', { name: /راجعت الأرقام/ }).click()
  await shot('24-wizard-ready')
  await page.keyboard.press('Escape')

  await page.goto(`${base}/batches?new=1`)
  await wizard.getByLabel('الجامعة').click()
  await page.getByRole('option', { name: 'جامعة حماة' }).click()
  await wizard.getByLabel('الفئة').click()
  await page.getByRole('option').first().click()
  await wizard.getByRole('button', { name: 'التالي' }).click()
  await wizard.getByLabel('عدد البطاقات').fill('1000')
  await wizard.getByRole('button', { name: 'التالي' }).click()
  await wizard.getByLabel('ملخص الدفعة').waitFor()
  await shot('29-wizard-first-batch-prefix-lock')
  await page.keyboard.press('Escape')

  for (const [id, name] of [
    [generated.id, '25-drawer-generated-export'],
    [printed.id, '26-drawer-printed-deliver'],
    [delivered.id, '27-drawer-delivered'],
    [disabled.id, '28-drawer-disabled'],
    [noOffice.id, '30-drawer-printed-no-office'],
    [pending.id, 'extra-drawer-pending-approval'],
  ]) {
    await page.goto(`${base}/batches/${id}`)
    await shot(name)
  }
  await page.goto(`${base}/batches/${delivered.id}`)
  await page.getByRole('dialog').getByRole('button', { name: 'تعطيل الدفعة' }).click()
  await shot('extra-disable-confirmation')
  await page.keyboard.press('Escape')
  await page.goto(`${base}/batches/${generated.id}`)
  await page.getByRole('button', { name: 'تصدير وتعليمها «مطبوعة»' }).click()
  await page.getByRole('link', { name: 'تنزيل ملف CSV' }).waitFor()
  // The link is on screen but never clicked: no CSV is downloaded.
  await shot('extra-export-result')

  const first = delivered.serial_from
  for (const [q, name] of [
    [first, '33-card-ready'],
    [printed.serial_from, '34-card-not-delivered'],
    [disabled.serial_from, '35-card-disabled-batch'],
    ['ZZZ-1', '36-card-not-found'],
  ]) {
    await page.goto(`${base}/cards/lookup?q=${encodeURIComponent(q)}`)
    await shot(name)
  }
}

/**
 * F3: verification, activation log, fraud alerts. Creates its data through the real API (students
 * register and upload a synthetic 1×1 PNG, activations with real and wrong codes), so it only runs against
 * the scratch backend (SCREENSHOT_BASE=http://localhost:5174 SCRATCH=1). The document area is masked in
 * every screenshot, card codes stay in memory, and the scratch documents are deleted at the end.
 */
async function f3() {
  if (process.env.SCRATCH !== '1')
    throw new Error('F3 screenshots create data: run them against the scratch backend (SCRATCH=1).')
  const req = page.request
  const json = { Accept: 'application/json' }
  const call = async (method, path, { token, data, multipart, headers = {} } = {}) => {
    const res = await req.fetch(`${base}/api${path}`, {
      method,
      headers: { ...json, ...(token ? { Authorization: `Bearer ${token}` } : {}), ...headers },
      ...(data ? { data } : {}),
      ...(multipart ? { multipart } : {}),
    })
    return res.json()
  }
  const admin = (
    await call('POST', '/admin/login', {
      data: { email: 'admin@dental.com', password: 'admin12345' },
    })
  ).token
  const png = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
    'base64',
  )
  const tag = Date.now().toString().slice(-6)
  const students = []
  for (const [i, name] of ['ريم قاسم', 'بلال نجّار', 'هبة العمر', 'مازن درويش'].entries()) {
    const reg = await call('POST', '/student/register', {
      data: {
        full_name: name,
        university_number: `2021${tag}${i}`,
        university_id: 1,
        academic_year: await yearCode(),
        phone: `0944${tag}${i}`,
        email: `shot.${tag}.${i}@example.test`,
        password: 'student-shot-123',
      },
    })
    const up = await call('POST', '/app/v1/verification', {
      token: reg.token,
      multipart: {
        document_type: 'university_card',
        document: { name: 'doc.png', mimeType: 'image/png', buffer: png },
      },
    })
    students.push({ ...reg, requestId: up.request_id })
  }

  // A delivered batch and two real activations (codes from the one-time CSV, kept in memory only).
  const batch = await call('POST', '/admin/batches', {
    token: admin,
    data: { university_id: 1, tier_id: 1, quantity: 5 },
    headers: { 'Idempotency-Key': `shot-f3-${tag}` },
  })
  const exp = await call('POST', `/admin/batches/${batch.id}/export`, {
    token: admin,
    data: { format: 'CSV' },
  })
  const csv = await (await req.get(exp.download_url)).text()
  const rows = csv
    .trim()
    .split(/\r?\n/)
    .slice(1)
    .map((l) => l.split(','))
  await call('POST', `/admin/batches/${batch.id}/deliver`, { token: admin, data: { office_id: 1 } })
  const doctor = (
    await call('POST', '/student/login', {
      data: { email: 'doctor.full@dental.com', password: 'student12345' },
    })
  ).token
  for (const r of rows.slice(0, 2)) {
    await call('POST', '/app/v1/activations', {
      token: doctor,
      data: { serial: r[0], code: r[1], method: 'qr', device_id: 'android-03be9f' },
    })
  }
  // Used card again, and wrong codes from a newly verified student (fraud alerts).
  await call('POST', '/app/v1/activations', {
    token: doctor,
    data: { serial: rows[0][0], code: rows[0][1], method: 'qr', device_id: 'android-03be9f' },
  })
  rows.length = 0
  const wrong = students[3]
  await call('POST', `/admin/verifications/${wrong.requestId}/decision`, {
    token: admin,
    data: { decision: 'approved' },
  })
  for (let i = 0; i < 5; i++) {
    await call('POST', '/app/v1/activations', {
      token: wrong.token,
      data: {
        serial: 'DM-000004',
        code: 'NOT-A-REAL-CODE',
        method: 'qr',
        device_id: 'android-e7c2d4',
      },
    })
  }

  await login()
  const docBox = page.locator('section[aria-labelledby^="verification-"] .border-dashed')
  await page.goto(`${base}/verifications`)
  await shot('extra-verifications-pick-one')
  await page.goto(`${base}/verifications/${students[0].requestId}`)
  await page.getByRole('img', { name: /^وثيقة / }).waitFor()
  await shot('41-verification-review', { mask: [docBox] })
  await page.getByRole('button', { name: 'رفض', exact: true }).click()
  await shot('42-verification-reject-without-reason', { mask: [docBox] })
  await page.getByLabel('سبب الرفض (مطلوب عند الرفض)').click()
  await page.getByRole('option', { name: 'الصورة غير واضحة' }).click()
  await page.getByRole('button', { name: 'رفض', exact: true }).click()
  await shot('extra-verification-reject-confirm', { mask: [docBox] })
  await page.keyboard.press('Escape')

  await page.goto(`${base}/activation-log`)
  await shot('55-activation-log-all', { fullPage: true })
  await page.goto(`${base}/activation-log?result=failed`)
  await shot('56-activation-log-failed', { fullPage: true })
  await page.goto(`${base}/activation-log?result=success`)
  await shot('57-activation-log-success', { fullPage: true })
  await page.goto(`${base}/activation-log`)
  await page.getByRole('button', { name: 'تمت المراجعة' }).first().click()
  await shot('extra-fraud-review')
  await page.keyboard.press('Escape')

  const queue = await call('GET', '/admin/verifications?status=pending&page_size=100', {
    token: admin,
  })
  for (const v of queue.data) {
    await call('POST', `/admin/verifications/${v.id}/decision`, {
      token: admin,
      data: { decision: 'approved' },
    })
  }
  await page.goto(`${base}/verifications`)
  await shot('62-verifications-empty')

  rmSync(resolve('.e2e-backend-storage/app/private/documents'), { recursive: true, force: true })
}

/**
 * F4: offices and students. Creates its data through the real API on the scratch backend
 * (SCREENSHOT_BASE=http://localhost:5174 SCRATCH=1): a university with four offices (prepaid overdue,
 * consignment with real activations and a payment, empty, prepaid settled), students with card and
 * manual subscriptions. Codes from the one-time CSV stay in memory. Names and phones are test data.
 */
async function f4() {
  if (process.env.SCRATCH !== '1')
    throw new Error('F4 screenshots create data: run them against the scratch backend (SCRATCH=1).')
  const req = page.request
  const json = { Accept: 'application/json' }
  const call = async (method, path, { token, data, multipart, headers = {} } = {}) => {
    const res = await req.fetch(`${base}/api${path}`, {
      method,
      headers: { ...json, ...(token ? { Authorization: `Bearer ${token}` } : {}), ...headers },
      ...(data ? { data } : {}),
      ...(multipart ? { multipart } : {}),
    })
    return res.json()
  }
  const admin = (
    await call('POST', '/admin/login', {
      data: { email: 'admin@dental.com', password: 'admin12345' },
    })
  ).token
  let n = 0
  const batch = async (university_id, tier_id, quantity) =>
    call('POST', '/admin/batches', {
      token: admin,
      data: { university_id, tier_id, quantity },
      headers: { 'Idempotency-Key': `shot-f4-${Date.now()}-${n++}` },
    })

  const uni = await call('POST', '/admin/universities', {
    token: admin,
    data: { name: 'جامعة البعث', city: 'حمص', prefix: 'BTH' },
  })
  const courses = []
  for (const name of [
    'طب الأسنان التحفظي',
    'جراحة الفم والوجه',
    'علاج جذور الأسنان',
    'تقويم الأسنان',
  ]) {
    courses.push(
      await call('POST', `/admin/universities/${uni.id}/courses`, {
        token: admin,
        data: {
          name,
          academic_year: await yearCode(),
          tasks: [{ task_name: 'حالة', patients_per_task: 3 }],
        },
      }),
    )
  }
  const tier = await call('POST', `/admin/universities/${uni.id}/tiers`, {
    token: admin,
    data: {
      name: 'مقرر واحد',
      course_count: 1,
      price: 100000,
      office_commission: 10000,
      validity_days: 180,
    },
  })
  const office = (name, deal_type) =>
    call('POST', `/admin/universities/${uni.id}/offices`, {
      token: admin,
      data: { name, deal_type },
    })
  const nour = await office('مكتب النور', 'prepaid')
  const yasmin = await office('مكتب الياسمين', 'consignment')
  const shahba = await office('مكتب الشهباء', 'consignment')
  const furat = await office('مكتب الفرات', 'prepaid')

  const deliver = async (officeId, qty, wantCodes = false) => {
    const b = await batch(uni.id, tier.id, qty)
    const exp = await call('POST', `/admin/batches/${b.id}/export`, {
      token: admin,
      data: { format: 'CSV' },
    })
    let rows = []
    if (wantCodes) {
      const csv = await (await req.get(exp.download_url)).text()
      rows = csv
        .trim()
        .split(/\r?\n/)
        .slice(1)
        .map((l) => l.split(','))
    }
    await call('POST', `/admin/batches/${b.id}/deliver`, {
      token: admin,
      data: { office_id: officeId },
    })
    return rows
  }
  await deliver(furat.id, 24) // ≤ the large-batch threshold (25): no approval step
  await deliver(nour.id, 10)
  const codes = await deliver(yasmin.id, 20, true)

  // Students of this university: one verified (activates cards → consignment entries), one pending.
  const png = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
    'base64',
  )
  const tag = Date.now().toString().slice(-6)
  const register = async (name, i) =>
    call('POST', '/student/register', {
      data: {
        full_name: name,
        university_number: `2021${tag}${i}`,
        university_id: uni.id,
        academic_year: await yearCode(),
        phone: `0933${tag}${i}`,
        email: `shot4.${tag}.${i}@example.test`,
        password: 'student-shot-123',
      },
    })
  const ahmad = await register('أحمد خالد الحسن', 1)
  const reem = await register('ريم قاسم', 2)
  for (const name of ['نور الدين حمدان', 'عمر الشيخ', 'بلال نجّار'])
    await register(name, name.length)
  const up = await call('POST', '/app/v1/verification', {
    token: ahmad.token,
    multipart: {
      document_type: 'university_card',
      document: { name: 'd.png', mimeType: 'image/png', buffer: png },
    },
  })
  await call('POST', `/app/v1/verification`, {
    token: reem.token,
    multipart: {
      document_type: 'university_card',
      document: { name: 'd.png', mimeType: 'image/png', buffer: png },
    },
  })
  await call('POST', `/admin/verifications/${up.request_id}/decision`, {
    token: admin,
    data: { decision: 'approved' },
  })
  for (const r of codes.slice(0, 3)) {
    await call('POST', '/app/v1/activations', {
      token: ahmad.token,
      data: { serial: r[0], code: r[1], method: 'qr', device_id: 'android-d41f7a' },
    })
  }
  codes.length = 0
  // Pick the three courses for the card credits.
  const subs = (await call('GET', `/admin/students/${ahmad.student.id}`, { token: admin }))
    .subscriptions
  for (const [i, sub] of subs.entries()) {
    await call('POST', `/app/v1/subscriptions/${sub.id}/course`, {
      token: ahmad.token,
      data: { course_id: courses[i % 3].id },
    })
  }

  await call('POST', `/admin/offices/${yasmin.id}/payments`, {
    token: admin,
    data: { amount: 100000, receipt_no: 'R-2274' },
    headers: { 'Idempotency-Key': `shot-f4-pay-${tag}-1` },
  })
  await call('POST', `/admin/offices/${nour.id}/payments`, {
    token: admin,
    data: { amount: 900000, receipt_no: 'R-2190' },
    headers: { 'Idempotency-Key': `shot-f4-pay-${tag}-2` },
  })
  // Overdue: the office never paid and its entries are 34 days old (SCRATCH database only).
  scratchSql(
    'UPDATE ledger_entries SET created_at = DATE_SUB(NOW(), INTERVAL 34 DAY) WHERE office_id = ?',
    [furat.id],
  )

  await login()
  await page.goto(`${base}/offices/${furat.id}?university_id=${uni.id}`)
  await shot('37-office-overdue')
  await page.goto(`${base}/offices/${shahba.id}?university_id=${uni.id}`)
  await shot('38-office-no-entries')
  await page.goto(`${base}/offices/${yasmin.id}?university_id=${uni.id}`)
  await page.getByLabel('رقم الإيصال').fill('R-2301')
  await page.getByRole('button', { name: 'تسجيل التحصيل' }).click()
  await shot('39-payment-without-amount')
  await page.getByLabel('المبلغ (ل.س)').fill('٢٠٬٠٠٠')
  await page.getByRole('button', { name: 'تسجيل التحصيل' }).click()
  await page.getByText('سُجّل تحصيل').waitFor()
  await shot('40-after-payment')
  await page.getByRole('button', { name: 'تسوية يدوية' }).click()
  const adj = page.getByRole('dialog')
  await adj.getByRole('radio', { name: 'إنقاص ما على المكتب' }).click()
  await adj.getByLabel('المبلغ (ل.س)').fill('10000')
  await adj.getByLabel('السبب').fill('تعويض عن بطاقة تالفة')
  await shot('extra-adjustment-form')
  await adj.getByRole('button', { name: 'مراجعة' }).click()
  await shot('extra-adjustment-review')
  await page.keyboard.press('Escape')
  await page.getByLabel('المبلغ (ل.س)').fill('200000')
  await page.getByLabel('رقم الإيصال').fill('R-2302')
  await page.getByRole('button', { name: 'تسجيل التحصيل' }).click()
  await page.getByText('دفعة زائدة').waitFor()
  await shot('extra-overpayment-credit')
  await page.goto(`${base}/offices?filter=overdue`)
  await shot('extra-offices-overdue-filter')

  await page.goto(`${base}/students/${ahmad.student.id}?university_id=${uni.id}`)
  await shot('43-student-verified')
  await page.getByRole('button', { name: 'منح رصيد يدوي' }).click()
  const credit = page.getByRole('dialog')
  await credit.getByLabel('المقرر').click()
  await page.locator('[role=option]:not([data-disabled])').first().click()
  await shot('45-manual-credit')
  await credit.getByRole('button', { name: 'منح الرصيد' }).click()
  await shot('46-manual-credit-missing-data')
  await page.keyboard.press('Escape')
  await page.getByRole('button', { name: 'تصحيح الجامعة' }).click()
  await page.getByRole('dialog').getByLabel('الجامعة الصحيحة').click()
  await page.getByRole('option', { name: 'جامعة حلب' }).click()
  await shot('47-change-university')
  await page.getByRole('dialog').getByRole('button', { name: 'نقل الطالب' }).click()
  await shot('extra-change-university-confirm')
  await page.keyboard.press('Escape')
  await page.getByRole('button', { name: 'إخفاء', exact: true }).click()
  await shot('extra-card-visibility-confirm')
  await page.keyboard.press('Escape')
  await page.goto(`${base}/students/${reem.student.id}?university_id=${uni.id}`)
  await shot('44-student-pending')

  rmSync(resolve('.e2e-backend-storage/app/private/documents'), { recursive: true, force: true })
}

/**
 * F5: patients and reports, panel users, account, Home. Builds test data through the real APIs on the
 * scratch backend (SCREENSHOT_BASE=http://localhost:5174 SCRATCH=1): a fully set-up university with a
 * student, a task, bookings and reports by test patients, a half set-up university, and test admins.
 * Names and phones are test data; the one card code from the CSV stays in memory.
 */
async function f5() {
  if (process.env.SCRATCH !== '1')
    throw new Error('F5 screenshots create data: run them against the scratch backend (SCRATCH=1).')
  const req = page.request
  const json = { Accept: 'application/json' }
  const call = async (method, path, { token, data, multipart, headers = {} } = {}) => {
    const res = await req.fetch(`${base}/api${path}`, {
      method,
      headers: { ...json, ...(token ? { Authorization: `Bearer ${token}` } : {}), ...headers },
      ...(data ? { data } : {}),
      ...(multipart ? { multipart } : {}),
    })
    return res.json()
  }
  const admin = (
    await call('POST', '/admin/login', {
      data: { email: 'admin@dental.com', password: 'admin12345' },
    })
  ).token
  const tag = Date.now().toString().slice(-6)

  // A fully set-up university (frame 02) with a verified student who has a task.
  const uni = await call('POST', '/admin/universities', {
    token: admin,
    data: { name: 'جامعة البعث', city: 'حمص', prefix: 'BTH' },
  })
  const course = await call('POST', `/admin/universities/${uni.id}/courses`, {
    token: admin,
    data: {
      name: 'مداواة الأسنان',
      academic_year: await yearCode(),
      tasks: [{ task_name: 'حشوة كومبوزيت', patients_per_task: 3 }],
    },
  })
  const tier = await call('POST', `/admin/universities/${uni.id}/tiers`, {
    token: admin,
    data: {
      name: 'مقرر واحد',
      course_count: 1,
      price: 100000,
      office_commission: 10000,
      validity_days: 180,
    },
  })
  const office = await call('POST', `/admin/universities/${uni.id}/offices`, {
    token: admin,
    data: { name: 'مكتب الفرات', deal_type: 'prepaid' },
  })
  const batch = await call('POST', '/admin/batches', {
    token: admin,
    data: { university_id: uni.id, tier_id: tier.id, quantity: 20 },
    headers: { 'Idempotency-Key': `shot-f5-${tag}` },
  })
  const exp = await call('POST', `/admin/batches/${batch.id}/export`, {
    token: admin,
    data: { format: 'CSV' },
  })
  const csv = await (await req.get(exp.download_url)).text()
  let [serial, code] = csv.trim().split(/\r?\n/)[1].split(',')
  await call('POST', `/admin/batches/${batch.id}/deliver`, {
    token: admin,
    data: { office_id: office.id },
  })
  const reg = await call('POST', '/student/register', {
    data: {
      full_name: 'عمر الشيخ',
      university_number: `2021${tag}`,
      university_id: uni.id,
      academic_year: await yearCode(),
      phone: `0944${tag}`,
      email: `shot5.${tag}@example.test`,
      password: 'student-shot-123',
    },
  })
  const png = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
    'base64',
  )
  const up = await call('POST', '/app/v1/verification', {
    token: reg.token,
    multipart: {
      document_type: 'university_card',
      document: { name: 'd.png', mimeType: 'image/png', buffer: png },
    },
  })
  await call('POST', `/admin/verifications/${up.request_id}/decision`, {
    token: admin,
    data: { decision: 'approved' },
  })
  const act = await call('POST', '/app/v1/activations', {
    token: reg.token,
    data: { serial, code, method: 'qr', device_id: 'android-d41f7a' },
  })
  serial = code = null
  const subId = act.credits[0].subscription_id ?? act.credits[0].id
  await call('POST', `/app/v1/subscriptions/${subId}/course`, {
    token: reg.token,
    data: { course_id: course.id },
  })
  const courses = await call('GET', `/admin/universities/${uni.id}/courses`, { token: admin })
  const defId = courses.find((c) => c.id === course.id).task_definitions[0].id
  const task = await call('POST', `/app/v1/subscriptions/${subId}/tasks`, {
    token: reg.token,
    data: { definition_id: defId, description: 'حالة حشوة لمريض بالغ', required_patients: 3 },
  })

  // Test patients: conditions, an accepted booking with an open report, a closed one, cancellations.
  const patient = async (name, city, i) =>
    call('POST', '/patient/register', {
      data: {
        full_name: name,
        age: 30 + i,
        gender: 'female',
        phone: `0955${tag}${i}`,
        email: `shotp.${tag}.${i}@example.test`,
        password: 'patient-shot-123',
        city,
      },
    })
  const rana = await patient('رنا داود', 'دمشق', 1)
  const conditions = await call('GET', '/app/v1/patient/medical-conditions', { token: rana.token })
  const list = Array.isArray(conditions) ? conditions : conditions.data
  const profile = (p, name, city, ids) =>
    call('PUT', '/app/v1/patient/profile', {
      token: p.token,
      data: {
        full_name: name,
        age: 33,
        gender: 'female',
        phone: '0955000000',
        city,
        condition_ids: ids,
        other_conditions_note: null,
      },
    })
  await profile(rana, 'رنا داود', 'دمشق', [list[0].id])
  const fadi = await patient('فادي سليمان', 'حمص', 2)
  await profile(fadi, 'فادي سليمان', 'حمص', [])
  const layla = await patient('ليلى منصور', 'دمشق', 3)
  await profile(layla, 'ليلى منصور', 'دمشق', [list[1].id, list[2].id])
  const book = async (p) =>
    (await call('POST', '/app/v1/patient/bookings', { token: p.token, data: { task_id: task.id } }))
      .id
  const b1 = await book(rana)
  await call('POST', `/app/v1/bookings/${b1}/accept`, { token: reg.token })
  const openReport = await call('POST', `/app/v1/patient/bookings/${b1}/report`, {
    token: rana.token,
    data: {
      type: 'student_unreachable',
      note: 'قُبل الحجز منذ يومين ولم يرد الطالب على ٣ اتصالات.',
    },
  })
  const b2 = await book(layla)
  await call('POST', `/app/v1/bookings/${b2}/accept`, { token: reg.token })
  const closedReport = await call('POST', `/app/v1/patient/bookings/${b2}/report`, {
    token: layla.token,
    data: { type: 'student_no_show', note: 'تأخر الطالب ساعة عن الموعد، وتمت الجلسة.' },
  })
  await call('POST', `/admin/reports/${closedReport.id}/actions`, {
    token: admin,
    data: { action: 'WARN' },
  })
  await call('POST', `/admin/reports/${closedReport.id}/actions`, {
    token: admin,
    data: { action: 'CLOSE' },
  })
  for (let i = 0; i < 3; i++) {
    const id = await book(fadi)
    await call('POST', `/app/v1/patient/bookings/${id}/cancel`, {
      token: fadi.token,
      data: { reason: 'تغيّر موعد سفري' },
    })
  }

  // Damascus (seed) half set up: a generated batch (frame 01: next step «الطباعة»).
  await call('POST', '/admin/batches', {
    token: admin,
    data: { university_id: 1, tier_id: 1, quantity: 10 },
    headers: { 'Idempotency-Key': `shot-f5-dm-${tag}` },
  })
  // Test admins (frame 61).
  for (const [full_name, role, i] of [
    ['سارة المصري', 'auditor', 1],
    ['محمد الحلبي', 'support', 2],
  ]) {
    await call('POST', '/admin/admins', {
      token: admin,
      data: {
        full_name,
        email: `shota.${tag}.${i}@example.test`,
        role,
        password: `shot-admin-pass-${i}${tag}`,
      },
    })
  }

  await login()
  await page.goto(`${base}/home?university_id=1`)
  await shot('01-home-university-in-setup', { fullPage: true })
  await page.goto(`${base}/home?university_id=${uni.id}`)
  await shot('02-home-university-ready', { fullPage: true })
  await page.goto(`${base}/patients`)
  await shot('58-patients-and-reports', { fullPage: true })
  await page.goto(`${base}/patients/${openReport.id}`)
  await shot('59-report-open')
  await page.getByRole('dialog').getByRole('button', { name: 'إيقاف ظهور كارته' }).click()
  await shot('extra-report-hide-card-confirm')
  await page.keyboard.press('Escape')
  await page.goto(`${base}/patients/${closedReport.id}`)
  await shot('60-report-closed')
  await page.goto(`${base}/admins`)
  await shot('61-panel-users')
  await page.getByRole('button', { name: 'دعوة مستخدم' }).click()
  await shot('extra-invite-user')
  await page.keyboard.press('Escape')
  await page.getByRole('button', { name: /^تعديل: سارة المصري/ }).click()
  await page.getByRole('dialog').getByRole('radio', { name: /^دعم/ }).click()
  await page.getByRole('dialog').getByRole('checkbox').click()
  await page.getByRole('dialog').getByRole('button', { name: 'حفظ' }).click()
  await shot('extra-edit-user-confirm')
  await page.keyboard.press('Escape')
  await page.goto(`${base}/account`)
  await shot('extra-account')

  rmSync(resolve('.e2e-backend-storage/app/private/documents'), { recursive: true, force: true })
}

await { F0: f0, F1: f1, F2: f2, F3: f3, F4: f4, F5: f5 }[phase]()
await browser.close()
console.warn(`Screenshots saved in ${out}/`)
