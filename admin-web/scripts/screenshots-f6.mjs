#!/usr/bin/env node
/**
 * F6: every page in the light AND the dark theme (docs/screenshots/F6/{light,dark}-*.png).
 * Creates its own test data through the real APIs, so it only runs against the SCRATCH backend
 * (SCRATCH=1, SCREENSHOT_BASE=http://localhost:5174 with the e2e Vite proxy to :8001). Names are test
 * data; the task photo is a synthetic gradient. Uploaded files are deleted at the end.
 * Usage: SCRATCH=1 SCREENSHOT_BASE=http://localhost:5174 node scripts/screenshots-f6.mjs
 */
import { chromium } from '@playwright/test'
import { mkdirSync, rmSync } from 'node:fs'
import { resolve } from 'node:path'
import { deflateSync } from 'node:zlib'

if (process.env.SCRATCH !== '1')
  throw new Error('F6 screenshots create data: run them against the scratch backend (SCRATCH=1).')
const base = process.env.SCREENSHOT_BASE ?? 'http://localhost:5174'
const out = 'docs/screenshots/F6'
mkdirSync(out, { recursive: true })
const PASSWORD = process.env.E2E_ADMIN_PASSWORD ?? 'admin12345'

/** Synthetic PNG (gradient + light square): no person, no document. */
function photo(width = 320, height = 240) {
  const table = Array.from({ length: 256 }, (_, n) => {
    let c = n
    for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1
    return c >>> 0
  })
  const crc = (buf) => {
    let c = 0xffffffff
    for (const b of buf) c = table[(c ^ b) & 0xff] ^ (c >>> 8)
    return (c ^ 0xffffffff) >>> 0
  }
  const chunk = (type, data) => {
    const len = Buffer.alloc(4)
    len.writeUInt32BE(data.length)
    const td = Buffer.concat([Buffer.from(type, 'ascii'), data])
    const sum = Buffer.alloc(4)
    sum.writeUInt32BE(crc(td))
    return Buffer.concat([len, td, sum])
  }
  const ihdr = Buffer.alloc(13)
  ihdr.writeUInt32BE(width, 0)
  ihdr.writeUInt32BE(height, 4)
  ihdr[8] = 8
  ihdr[9] = 2
  const raw = Buffer.alloc((width * 3 + 1) * height)
  for (let y = 0; y < height; y++) {
    const row = y * (width * 3 + 1)
    for (let x = 0; x < width; x++) {
      const inside = x > width * 0.35 && x < width * 0.65 && y > height * 0.3 && y < height * 0.7
      const i = row + 1 + x * 3
      raw[i] = inside ? 245 : 49 + Math.round((x / width) * 60)
      raw[i + 1] = inside ? 242 : 87 + Math.round((y / height) * 60)
      raw[i + 2] = inside ? 235 : 120
    }
  }
  return Buffer.concat([
    Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
    chunk('IHDR', ihdr),
    chunk('IDAT', deflateSync(raw)),
    chunk('IEND', Buffer.alloc(0)),
  ])
}

const browser = await chromium.launch(
  process.env.E2E_CHANNEL ? { channel: process.env.E2E_CHANNEL } : {},
)

// ---- data (real API calls) -----------------------------------------------------------------
const api = await (await browser.newContext()).request
const json = { Accept: 'application/json' }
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
async function call(method, path, { token, data, multipart, headers = {} } = {}) {
  const res = await api.fetch(`${base}/api${path}`, {
    method,
    headers: { ...json, ...(token ? { Authorization: `Bearer ${token}` } : {}), ...headers },
    ...(data ? { data } : {}),
    ...(multipart ? { multipart } : {}),
  })
  if (!res.ok()) throw new Error(`${method} ${path}: ${res.status()} ${await res.text()}`)
  return res.json()
}
const admin = (
  await call('POST', '/admin/login', { data: { email: 'admin@dental.com', password: PASSWORD } })
).token
const tag = Date.now().toString().slice(-6)
const prefix = 'S' + tag.slice(-3).replace(/\d/g, (d) => 'ABCDEFGHIJ'[Number(d)])

const uni = await call('POST', '/admin/universities', {
  token: admin,
  data: { name: `جامعة الشام ${tag}`, city: 'دمشق', prefix },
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
  data: { name: `مكتب الياسمين ${tag}`, deal_type: 'prepaid' },
})
const batch = await call('POST', '/admin/batches', {
  token: admin,
  data: { university_id: uni.id, tier_id: tier.id, quantity: 10 },
  headers: { 'Idempotency-Key': `shot-f6-${tag}` },
})
const exp = await call('POST', `/admin/batches/${batch.id}/export`, {
  token: admin,
  data: { format: 'CSV' },
})
const csv = await (await api.get(exp.download_url)).text()
let [serial, code] = csv.trim().split(/\r?\n/)[1].split(',')
await call('POST', `/admin/batches/${batch.id}/deliver`, {
  token: admin,
  data: { office_id: office.id },
})
async function student(name, i) {
  const reg = await call('POST', '/student/register', {
    data: {
      full_name: name,
      university_number: `2022${tag}${i}`,
      university_id: uni.id,
      academic_year: await yearCode(),
      phone: `0933${tag}${i}`.slice(0, 10),
      email: `shot6.${tag}.${i}@example.test`,
      password: 'student-shot-123',
    },
  })
  const up = await call('POST', '/app/v1/verification', {
    token: reg.token,
    multipart: {
      document_type: 'university_card',
      document: { name: 'd.png', mimeType: 'image/png', buffer: photo(200, 130) },
    },
  })
  return { ...reg, requestId: up.request_id }
}
const verified = await student('سلمى الأحمد', 1)
await call('POST', `/admin/verifications/${verified.requestId}/decision`, {
  token: admin,
  data: { decision: 'approved' },
})
const pending = await student('كريم الخطيب', 2)
const act = await call('POST', '/app/v1/activations', {
  token: verified.token,
  data: { serial, code, method: 'qr', device_id: `android-${tag}`, platform: 'android' },
})
serial = code = null
const subId = act.credits[0].subscription_id ?? act.credits[0].id
await call('POST', `/app/v1/subscriptions/${subId}/course`, {
  token: verified.token,
  data: { course_id: course.id },
})
const courses = await call('GET', `/admin/universities/${uni.id}/courses`, { token: admin })
const defId = courses.find((c) => c.id === course.id).task_definitions[0].id
await call('POST', `/app/v1/subscriptions/${subId}/tasks`, {
  token: verified.token,
  multipart: {
    definition_id: String(defId),
    description: 'حالة حشوة لمريض بالغ',
    required_patients: '3',
    'images[0]': { name: 'a.png', mimeType: 'image/png', buffer: photo() },
  },
})
// A failed activation (wrong code) for the log.
await api.fetch(`${base}/api/app/v1/activations`, {
  method: 'POST',
  headers: { ...json, Authorization: `Bearer ${verified.token}` },
  data: {
    serial: `${prefix}-000002`,
    code: 'WRONG-CODE',
    method: 'manual',
    device_id: `android-${tag}`,
    platform: 'android',
  },
})
const reports = await call('GET', '/admin/reports?status=open', { token: admin })
const reportId = reports.data[0]?.id

// ---- pages --------------------------------------------------------------------------------
const pages = [
  ['home', `/home?university_id=${uni.id}`],
  ['universities', '/universities'],
  ['university-courses', `/universities/${uni.id}/courses`],
  ['university-tiers', `/universities/${uni.id}/tiers`],
  ['university-batches', `/universities/${uni.id}/batches`],
  ['university-settings', `/universities/${uni.id}/settings`],
  ['batches', '/batches'],
  ['batch-drawer', `/batches/${batch.id}`],
  ['card-lookup', `/cards/lookup?q=${prefix}-000001`],
  ['offices', `/offices/${office.id}`],
  ['verifications', '/verifications'],
  ['verification-review', `/verifications/${pending.requestId}`],
  ['students', `/students/${verified.student.id}`],
  ['patients', '/patients'],
  ...(reportId ? [['report-drawer', `/patients/${reportId}`]] : []),
  ['activation-log', '/activation-log'],
  ['admins', '/admins'],
  ['account', '/account'],
  ['forbidden', '/403'],
  ['not-found', '/no-such-page'],
]

for (const theme of ['light', 'dark']) {
  const context = await browser.newContext({
    viewport: { width: 1440, height: 900 },
    locale: 'ar',
    timezoneId: 'Asia/Damascus',
    colorScheme: theme,
  })
  const page = await context.newPage()
  const shot = async (name, opts = {}) => {
    await page.waitForLoadState('networkidle')
    await page.waitForTimeout(400)
    await page.screenshot({ path: `${out}/${theme}-${name}.png`, ...opts })
  }

  await page.goto(`${base}/login`)
  await shot('login')
  // MFA step (no real MFA locally: the login answer is simulated for this one picture).
  await page.route('**/api/admin/login', (r) =>
    r.fulfill({ json: { mfa_required: true, challenge: 'shot', expires_in: 300 } }),
  )
  await page.getByLabel('البريد الإلكتروني').fill('admin@dental.com')
  await page.getByLabel('كلمة المرور').fill(PASSWORD)
  await page.getByRole('button', { name: 'دخول' }).click()
  await page.waitForTimeout(300)
  await shot('login-mfa')
  await page.unroute('**/api/admin/login')

  await page.goto(`${base}/login`)
  await page.getByLabel('البريد الإلكتروني').fill('admin@dental.com')
  await page.getByLabel('كلمة المرور').fill(PASSWORD)
  await page.getByRole('button', { name: 'دخول' }).click()
  await page.waitForURL(/\/home$/)

  for (const [name, path] of pages) {
    await page.goto(`${base}${path}`)
    await shot(name, { fullPage: true })
  }

  // Dialogs and toasts.
  await page.goto(`${base}/batches`)
  await page.getByRole('button', { name: 'دفعة جديدة' }).click()
  await shot('wizard')
  await page.keyboard.press('Escape')
  await page.goto(`${base}/students/${verified.student.id}`)
  await page.getByRole('button', { name: /حذف الصورة ١/ }).click()
  await shot('confirm-remove-photo')
  await page.keyboard.press('Escape')
  await page.goto(`${base}/universities`)
  await page.getByRole('button', { name: 'إضافة جامعة' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'إضافة والمتابعة' }).click()
  await shot('modal-errors')
  await page.keyboard.press('Escape')
  await context.close()
}

rmSync(resolve('.e2e-backend-storage/app/private/documents'), { recursive: true, force: true })
rmSync(resolve('.e2e-backend-storage/app/public/task-images'), { recursive: true, force: true })
await browser.close()
console.warn(`Screenshots saved in ${out}/`)
