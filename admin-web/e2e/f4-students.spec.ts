import { expect, test, type Page } from '@playwright/test'
import { login, nav, USERS } from './helpers'
import {
  TINY_PNG,
  adminToken,
  auth,
  defaultYear,
  registerStudent,
  universityId,
  uploadDocument,
  type TestStudent,
} from './f3-support'
import { createCourse, createUniversity, prefixFor } from './f4-support'

/**
 * F4 students and support against the scratch backend, real requests only: students register (and
 * one uploads a document and is approved) through the real APIs; support grants manual credits up to
 * its cap (the next one is refused), an auditor grants more; `course_already_held`; the unverified
 * warning; changing the university puts subscriptions on hold; card visibility and its 409. The search
 * text (a phone number here) must never reach the page URL.
 */
test.describe.configure({ mode: 'serial' })
test.use({ trace: 'off', video: 'off', screenshot: 'off' })

const ar = (n: number) => new Intl.NumberFormat('ar-EG').format(n)
const RUN = Date.now().toString().slice(-8)
const UNI = `جامعة الدعم ${RUN}`
const COURSES = ['مقرر أ', 'مقرر ب', 'مقرر ج', 'مقرر د'] as const
const courseIds: Record<string, number> = {}
let verified: TestStudent
let pending: TestStudent

function profile(page: Page) {
  return page.locator('section[aria-labelledby^="student-"]')
}

async function grantViaApi(page: Page, role: keyof typeof USERS, student: number, course: string) {
  const token = await adminToken(page.request, USERS[role])
  return page.request.post(`/api/admin/students/${student}/manual-credits`, {
    headers: auth(token),
    data: { course_id: courseIds[course], reason: 'damaged_card', ticket_ref: `API-${RUN}` },
  })
}

async function openCredit(page: Page, name: string) {
  await profile(page).getByRole('button', { name: 'منح رصيد يدوي' }).click()
  return page.getByRole('dialog', { name: `منح رصيد يدوي · ${name}` })
}

async function fillCredit(
  page: Page,
  dialog: ReturnType<Page['getByRole']>,
  course: string,
  ticket: string,
) {
  await dialog.getByLabel('المقرر').click()
  await page.getByRole('option', { name: course, exact: true }).click()
  await dialog.getByLabel('السبب').click()
  await page.getByRole('option', { name: 'رمز QR لا يُقرأ' }).click()
  await dialog.getByLabel('مرجع البلاغ').fill(ticket)
}

test.beforeAll(async ({ request }) => {
  const token = await adminToken(request, USERS.super_admin)
  const uni = await createUniversity(request, token, UNI, prefixFor('S', RUN))
  for (const name of COURSES)
    courseIds[name] = (await createCourse(request, token, uni.id, name)).id
  verified = await registerStudent(request, uni.id, `طالبة الدعم ${RUN}`, `v${RUN.slice(0, 7)}1`)
  pending = await registerStudent(request, uni.id, `طالب غير موثّق ${RUN}`, `p${RUN.slice(0, 7)}2`)
  const requestId = await uploadDocument(request, verified, {
    name: 'id.png',
    mimeType: 'image/png',
    buffer: TINY_PNG,
  })
  const res = await request.post(`/api/admin/verifications/${requestId}/decision`, {
    headers: auth(token),
    data: { decision: 'approved' },
  })
  expect(res.ok()).toBe(true)
})

test('support: search by phone stays out of the URL; profile; manual credits up to the cap', async ({
  page,
}) => {
  await login(page, 'support')
  await nav(page).getByRole('link', { name: 'الطلاب والدعم' }).click()
  await expect(page.getByRole('heading', { level: 1, name: 'الطلاب والدعم' })).toBeVisible()

  await page.getByRole('searchbox', { name: 'بحث' }).fill(verified.phone)
  const row = page.getByRole('row', { name: new RegExp(verified.name) })
  await expect(row).toBeVisible()
  await expect(page.getByRole('row', { name: new RegExp(pending.name) })).toHaveCount(0)
  expect(page.url()).not.toContain(verified.phone)
  await row.click()
  await expect(page).toHaveURL(new RegExp(`/students/${verified.id}$`))
  expect(page.url()).not.toContain(verified.phone)
  // The search survives opening a profile (component state).
  await expect(page.getByRole('searchbox', { name: 'بحث' })).toHaveValue(verified.phone)

  const p = profile(page)
  await expect(p.getByRole('heading', { name: verified.name })).toBeVisible()
  await expect(p).toContainText('موثّق')
  const year = await defaultYear(page.request)
  await expect(p).toContainText(`${UNI} · ${year.name_ar}`)
  await expect(p).toContainText(verified.phone)
  await expect(p).toContainText(`${ar(0)} من ${ar(5)}`)
  await expect(p).toContainText('لم يفعّل بطاقة بعد')
  await expect(p.getByTestId('card-visibility')).toHaveText('ظاهر للمرضى')
  await expect(p).toContainText('لا حجوزات')
  await expect(p).toContainText('لا اشتراكات بعد.')
  // Support: no card visibility action.
  await expect(p.getByRole('button', { name: 'إخفاء' })).toHaveCount(0)

  // First credit, with the cap shown and validation under the fields.
  let dialog = await openCredit(page, verified.name)
  await expect(dialog.getByTestId('credit-cap')).toContainText(`${ar(0)} من ${ar(2)}`)
  await dialog.getByRole('button', { name: 'منح الرصيد' }).click()
  await expect(dialog.getByText('اختر المقرر.')).toBeVisible()
  await expect(dialog.getByText('اختر السبب.')).toBeVisible()
  await expect(dialog.getByText('اكتب مرجع البلاغ.')).toBeVisible()
  await fillCredit(page, dialog, COURSES[0], `TCK-${RUN}-1`)
  await dialog.getByRole('button', { name: 'منح الرصيد' }).click()
  await expect(
    page.getByText(`مُنح ${verified.name} رصيداً يدوياً في ${COURSES[0]}.`),
  ).toBeVisible()
  const subs = p.getByRole('table', { name: 'اشتراكات الطالب' })
  await expect(subs.getByRole('row', { name: new RegExp(COURSES[0]) })).toContainText(
    'يدوي · رمز QR لا يُقرأ',
  )
  await expect(subs.getByRole('row', { name: new RegExp(COURSES[0]) })).toContainText(
    `TCK-${RUN}-1`,
  )

  // Second credit: the modal is open when another support agent grants course ب; this submit is
  // the third → 403 manual_credit_cap_reached, explained.
  dialog = await openCredit(page, verified.name)
  await expect(dialog.getByTestId('credit-cap')).toContainText(`${ar(1)} من ${ar(2)}`)
  await fillCredit(page, dialog, COURSES[2], `TCK-${RUN}-3`)
  expect((await grantViaApi(page, 'support', verified.id, COURSES[1])).status()).toBe(201)
  await dialog.getByRole('button', { name: 'منح الرصيد' }).click()
  await expect(dialog.getByRole('alert')).toContainText('دورك يسمح بـ 2 كحد أقصى')
  await page.keyboard.press('Escape')
  await expect(p.getByRole('button', { name: 'منح رصيد يدوي' })).toBeDisabled()
  await expect(p.getByTestId('cap-reached')).toContainText(`(${ar(2)} من ${ar(2)})`)

  const third = await grantViaApi(page, 'support', verified.id, COURSES[2])
  expect(third.status()).toBe(403)
  expect((await third.json()).code).toBe('manual_credit_cap_reached')
})

test('auditor grants beyond the support cap; course_already_held (409) under the course', async ({
  page,
}) => {
  await login(page, 'auditor')
  await page.goto(`/students/${verified.id}`)
  const p = profile(page)
  await expect(p.getByRole('button', { name: 'منح رصيد يدوي' })).toBeEnabled()

  let dialog = await openCredit(page, verified.name)
  await expect(dialog.getByTestId('credit-cap')).toHaveCount(0) // no cap for the auditor
  await dialog.getByLabel('المقرر').click()
  // Courses with a valid subscription are disabled.
  await expect(
    page.getByRole('option', { name: `${COURSES[0]} (لديه اشتراك ساري)` }),
  ).toHaveAttribute('data-disabled', '')
  await page.keyboard.press('Escape')
  await fillCredit(page, dialog, COURSES[2], `TCK-${RUN}-4`)
  await dialog.getByRole('button', { name: 'منح الرصيد' }).click()
  await expect(
    page.getByText(`مُنح ${verified.name} رصيداً يدوياً في ${COURSES[2]}.`),
  ).toBeVisible()

  // Course د is granted elsewhere while this modal is open → 409 under the course.
  dialog = await openCredit(page, verified.name)
  await fillCredit(page, dialog, COURSES[3], `TCK-${RUN}-5`)
  expect((await grantViaApi(page, 'auditor', verified.id, COURSES[3])).status()).toBe(201)
  await dialog.getByRole('button', { name: 'منح الرصيد' }).click()
  await expect(dialog.getByText('لدى الطالب رصيد ساري لهذا المقرر.')).toBeVisible()
  await page.keyboard.press('Escape')
  await expect(p.getByRole('table', { name: 'اشتراكات الطالب' }).getByRole('row')).toHaveCount(5)
})

test('unverified student: non-blocking warning, the credit is still granted', async ({ page }) => {
  await login(page, 'auditor')
  await page.goto(`/students/${pending.id}`)
  const p = profile(page)
  await expect(p).toContainText('بانتظار التوثيق')
  // A reviewer sees the shortcut to the verification queue.
  await expect(p.getByRole('link', { name: 'راجع وثيقته' })).toBeVisible()
  const dialog = await openCredit(page, pending.name)
  await expect(dialog.getByText(/الطالب غير موثّق بعد/)).toBeVisible()
  await fillCredit(page, dialog, COURSES[0], `TCK-${RUN}-6`)
  await dialog.getByRole('button', { name: 'منح الرصيد' }).click()
  await expect(page.getByText(`مُنح ${pending.name} رصيداً يدوياً في ${COURSES[0]}.`)).toBeVisible()
})

test('change university: warning, confirmation, subscriptions on hold (nothing deleted)', async ({
  page,
}) => {
  await login(page, 'support')
  await page.goto(`/students/${verified.id}`)
  const p = profile(page)
  await p.getByRole('button', { name: 'تصحيح الجامعة' }).click()
  let dialog = page.getByRole('dialog', { name: `تصحيح جامعة · ${verified.name}` })
  await expect(dialog).toContainText(
    `سيُعلَّق رصيد الطالب الحالي (${ar(4)} مقرر) لأنه مرتبط ب${UNI}`,
  )
  await dialog.getByRole('button', { name: 'نقل الطالب' }).click()
  await expect(dialog.getByText('اختر الجامعة الصحيحة.')).toBeVisible()
  await dialog.getByLabel('الجامعة الصحيحة').click()
  await expect(page.getByRole('option', { name: UNI })).toHaveCount(0) // never the current one
  await page.getByRole('option', { name: 'جامعة حلب' }).click()
  await dialog.getByRole('button', { name: 'نقل الطالب' }).click()
  dialog = page.getByRole('dialog', { name: `تأكيد نقل ${verified.name}` })
  await expect(dialog).toContainText(`من ${UNI} إلى جامعة حلب`)
  await dialog.getByRole('button', { name: 'تأكيد النقل' }).click()
  await expect(page.getByText(`نُقل ${verified.name} إلى جامعة حلب.`)).toBeVisible()
  await expect(p).toContainText(`نُقل الطالب إلى جامعة حلب، وعُلِّق ${ar(4)} اشتراك`)
  await expect(p).toContainText(`جامعة حلب · ${(await defaultYear(page.request)).name_ar}`)
  await expect(p.getByRole('table', { name: 'اشتراكات الطالب' }).getByText('معلّق')).toHaveCount(4)

  const token = await adminToken(page.request, USERS.support)
  const detail = await (
    await page.request.get(`/api/admin/students/${verified.id}`, { headers: auth(token) })
  ).json()
  expect((detail.subscriptions as { held: boolean }[]).every((s) => s.held)).toBe(true)
  expect(detail.subscriptions).toHaveLength(4)
  const same = await page.request.post(`/api/admin/students/${verified.id}/change-university`, {
    headers: auth(token),
    data: { university_id: await universityId(page.request, token, 'جامعة حلب') },
  })
  expect(same.status()).toBe(422)
  expect((await same.json()).code).toBe('same_university')
})

test('card visibility: hide with a reason, then the 409 when it changed elsewhere', async ({
  page,
}) => {
  await login(page, 'super_admin')
  await page.goto(`/students/${verified.id}`)
  const p = profile(page)
  await p.getByRole('button', { name: 'إخفاء', exact: true }).click()
  let dialog = page.getByRole('dialog', { name: `إخفاء كارت ${verified.name} عن المرضى` })
  await dialog.getByLabel(/السبب/).fill('بلاغ مريض قيد المراجعة')
  await dialog.getByRole('button', { name: 'إخفاء الكارت' }).click()
  await expect(page.getByText(`أُخفي كارت ${verified.name}.`)).toBeVisible()
  await expect(p.getByTestId('card-visibility')).toHaveText('مخفي عن المرضى')

  // Open «إظهار», but another admin shows the card first → 409 card_visibility_unchanged, explained.
  await p.getByRole('button', { name: 'إظهار', exact: true }).click()
  dialog = page.getByRole('dialog', { name: `إظهار كارت ${verified.name} للمرضى` })
  const token = await adminToken(page.request, USERS.auditor)
  const res = await page.request.post(`/api/admin/students/${verified.id}/card-visibility`, {
    headers: auth(token),
    data: { visible: true },
  })
  expect(res.ok()).toBe(true)
  await dialog.getByRole('button', { name: 'إظهار الكارت' }).click()
  await expect(page.getByText(/حالة الكارت تغيّرت من مكان آخر/)).toBeVisible()
  await expect(p.getByTestId('card-visibility')).toHaveText('ظاهر للمرضى')
})
