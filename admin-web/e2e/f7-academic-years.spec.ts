import { expect, test, type APIRequestContext, type Page } from '@playwright/test'
import { login, nav, USERS } from './helpers'
import {
  TINY_PNG,
  adminToken,
  auth,
  defaultYear,
  publicYears,
  registerStudent,
  uploadDocument,
  type TestStudent,
} from './f3-support'
import { createCourse, createUniversity, prefixFor } from './f4-support'

/**
 * Academic years (backend product decision 2) on the scratch backend, real requests only:
 * the super admin adds a year in the panel and creates a course for it through the UI; a student
 * registers with it through the real student-app API (codes taken from the public years endpoint) and
 * is offered only the courses of their year. Deactivating the year (with its confirmation) closes it
 * to new registrations while the existing student and course keep working. Support and auditor can
 * read the page but see no write controls, and the API answers them 403.
 * Cleanup: there is no delete endpoint, so the year is left inactive at the end.
 */
test.describe.configure({ mode: 'serial' })

const RUN = Date.now().toString().slice(-8)
const CODE = `e2e_${RUN}`
const NAME = `السنة التجريبية ${RUN}`
const UNI = `جامعة السنوات ${RUN}`
const COURSE = `مقرر السنة ${RUN}`
const OTHER_COURSE = `مقرر سنة أخرى ${RUN}`

let superToken = ''
let universityId = 0
let yearId = 0
let student: TestStudent

const yearsTable = (page: Page) => page.getByRole('table', { name: 'السنوات الدراسية' })
const yearRow = (page: Page) => yearsTable(page).getByRole('row', { name: new RegExp(NAME) })

async function availableCourses(request: APIRequestContext, s: TestStudent) {
  const res = await request.get('/api/app/v1/courses/available', { headers: auth(s.token) })
  expect(res.ok(), await res.text()).toBe(true)
  return (
    (await res.json()) as {
      data: { name: string; academic_year: string; academic_year_label: string }[]
    }
  ).data
}

test.beforeAll(async ({ request }) => {
  superToken = await adminToken(request, USERS.super_admin)
  const uni = await createUniversity(request, superToken, UNI, prefixFor('Y', RUN))
  universityId = uni.id
  // A course of another (existing) year in the same university: the new student must not see it.
  await createCourse(request, superToken, universityId, OTHER_COURSE)
})

test.afterAll(async ({ request }) => {
  // No delete in the API: leave the test year inactive.
  if (yearId) {
    await request.patch(`/api/admin/academic-years/${yearId}`, {
      headers: auth(superToken),
      data: { is_active: false },
    })
  }
})

test('super admin adds a year, creates a course for it; a student of that year sees only its courses', async ({
  page,
  request,
}) => {
  await login(page, 'super_admin')
  await nav(page).getByRole('link', { name: 'السنوات الدراسية' }).click()
  await expect(page).toHaveURL(/\/academic-years$/)
  await expect(page.getByRole('heading', { level: 1, name: 'السنوات الدراسية' })).toBeVisible()
  // The seed's years are listed with their code (left-to-right).
  const existing = await defaultYear(request)
  await expect(
    yearsTable(page).getByRole('row', { name: new RegExp(existing.name_ar) }),
  ).toContainText(existing.code)

  await page.getByRole('button', { name: 'سنة جديدة' }).click()
  const dialog = page.getByRole('dialog', { name: 'سنة دراسية جديدة' })
  const code = dialog.getByLabel('الرمز')
  // Client check, same rule as the API.
  await code.fill('Third Year')
  await dialog.getByLabel('الاسم بالعربية').fill(NAME)
  await dialog.getByRole('button', { name: 'إضافة السنة' }).click()
  await expect(
    dialog.getByText('الرمز يقبل الأحرف الإنجليزية الصغيرة والأرقام و _ فقط.'),
  ).toBeVisible()
  await expect(code).toHaveAttribute('aria-invalid', 'true')
  // Server check: an existing code is refused (422), shown under the field.
  await code.fill(existing.code)
  await dialog.getByRole('button', { name: 'إضافة السنة' }).click()
  await expect(dialog.getByText(/مستخدمة من قبل/)).toBeVisible()
  await expect(code).toHaveAttribute('aria-invalid', 'true')

  await code.fill(CODE)
  await dialog.getByLabel('الترتيب').fill('٩٠')
  await dialog.getByRole('button', { name: 'إضافة السنة' }).click()
  await expect(dialog).toBeHidden()
  await expect(page.getByText('أُضيفت السنة الدراسية.')).toBeVisible()
  await expect(yearRow(page)).toContainText(CODE)
  await expect(yearRow(page).getByTestId('year-status')).toHaveText('مفعّلة')

  const created = (
    (await (
      await request.get('/api/admin/academic-years', { headers: auth(superToken) })
    ).json()) as { data: { id: number; code: string }[] }
  ).data.find((y) => y.code === CODE)
  expect(created).toBeTruthy()
  yearId = created!.id

  // A course for the new year, through the course modal (the select lists the API's active years).
  await page.goto(`/universities/${universityId}/courses`)
  await page.getByRole('button', { name: 'مقرر جديد' }).click()
  const courseDialog = page.getByRole('dialog', { name: /مقرر جديد/ })
  await courseDialog.getByLabel('اسم المقرر').fill(COURSE)
  await courseDialog.getByLabel('السنة').click()
  await page.getByRole('option', { name: NAME, exact: true }).click()
  await courseDialog.getByLabel('اسم المهمة ١').fill('حشوة')
  await courseDialog.getByLabel('سقف المرضى للمهمة ١').fill('٢')
  await courseDialog.getByRole('button', { name: 'إضافة المقرر' }).click()
  await expect(courseDialog).toBeHidden()
  const courses = page.getByRole('table', { name: 'المقررات' })
  await expect(courses.getByRole('row', { name: new RegExp(COURSE) })).toContainText(NAME)
  await expect(courses.getByRole('row', { name: new RegExp(OTHER_COURSE) })).toContainText(
    existing.name_ar,
  )

  // The student app's sign-up options come from the public endpoint (no token).
  const options = await publicYears(request)
  expect(options.map((y) => y.code)).toContain(CODE)
  student = await registerStudent(request, universityId, `طالب السنة ${RUN}`, `y${RUN}`, CODE)
  const requestId = await uploadDocument(request, student, {
    name: 'id.png',
    mimeType: 'image/png',
    buffer: TINY_PNG,
  })
  const decision = await request.post(`/api/admin/verifications/${requestId}/decision`, {
    headers: auth(superToken),
    data: { decision: 'approved' },
  })
  expect(decision.ok(), await decision.text()).toBe(true)

  const offered = await availableCourses(request, student)
  expect(offered.map((c) => c.name)).toEqual([COURSE])
  expect(offered.every((c) => c.academic_year === CODE && c.academic_year_label === NAME)).toBe(
    true,
  )

  // Usage counts on the page.
  await page.goto('/academic-years')
  await expect(yearRow(page)).toContainText(/١.*١/)

  // The students table and profile show the year's name.
  await page.goto(`/students/${student.id}`)
  await expect(page.locator('main')).toContainText(`${UNI} · ${NAME}`)
})

test('deactivating asks for confirmation; new registrations are refused, existing data keeps working', async ({
  page,
  request,
}) => {
  await login(page, 'super_admin')
  await page.goto('/academic-years')
  await yearsTable(page)
    .getByRole('button', { name: `تعديل: ${NAME}` })
    .click()
  const dialog = page.getByRole('dialog', { name: `تعديل: ${NAME}` })
  await expect(dialog.getByLabel('الرمز')).toBeDisabled()
  await dialog.getByRole('checkbox', { name: 'مفعّلة' }).click()
  await dialog.getByRole('button', { name: 'حفظ' }).click()

  const confirm = page.getByRole('dialog', { name: `إيقاف ${NAME}؟` })
  await expect(confirm).toContainText('لن تظهر هذه السنة في التسجيلات الجديدة')
  await expect(confirm).toContainText('الطلاب والمقررات الحالية المرتبطة بها لا تتأثر')
  await expect(confirm).toContainText(/مرتبطة الآن بـ ١ مقرر و١ طالب/)
  await confirm.getByRole('button', { name: 'إيقاف السنة' }).click()
  await expect(confirm).toBeHidden()
  await expect(yearRow(page).getByTestId('year-status')).toHaveText('موقوفة')

  // Closed to the apps: gone from the public list, a new registration with it is refused.
  expect((await publicYears(request)).map((y) => y.code)).not.toContain(CODE)
  const refused = await request.post('/api/student/register', {
    headers: { Accept: 'application/json' },
    data: {
      full_name: `طالب مرفوض ${RUN}`,
      university_number: `E2E-n${RUN}`,
      university_id: universityId,
      academic_year: CODE,
      phone: `09${RUN}`,
      email: `e2e.n${RUN}@example.test`,
      password: 'student-e2e-123',
    },
  })
  expect(refused.status()).toBe(422)
  expect(((await refused.json()) as { errors: Record<string, string[]> }).errors).toHaveProperty(
    'academic_year',
  )

  // The existing student and course are unaffected.
  const me = await request.get('/api/student/me', { headers: auth(student.token) })
  expect(me.ok()).toBe(true)
  expect(await me.json()).toMatchObject({ academic_year: CODE, academic_year_label: NAME })
  expect((await availableCourses(request, student)).map((c) => c.name)).toEqual([COURSE])

  await page.goto(`/universities/${universityId}/courses`)
  const courses = page.getByRole('table', { name: 'المقررات' })
  await expect(courses.getByRole('row', { name: new RegExp(COURSE) })).toContainText(NAME)
  // A new course can no longer pick it.
  await page.getByRole('button', { name: 'مقرر جديد' }).click()
  const courseDialog = page.getByRole('dialog', { name: /مقرر جديد/ })
  await courseDialog.getByLabel('السنة').click()
  await expect(page.getByRole('option').first()).toBeVisible()
  await expect(page.getByRole('option', { name: NAME })).toHaveCount(0)
  await page.keyboard.press('Escape')
})

for (const role of ['support', 'auditor'] as const) {
  test(`${role} reads the page without write controls; the API answers 403`, async ({
    page,
    request,
  }) => {
    await login(page, role)
    await nav(page).getByRole('link', { name: 'السنوات الدراسية' }).click()
    await expect(yearRow(page)).toContainText(CODE)
    await expect(page.getByRole('button', { name: 'سنة جديدة' })).toHaveCount(0)
    await expect(page.getByRole('button', { name: /^تعديل:/ })).toHaveCount(0)
    await expect(page.getByText('الإضافة والتعديل للمدير العام فقط.')).toBeVisible()

    const token = await adminToken(request, USERS[role])
    const post = await request.post('/api/admin/academic-years', {
      headers: auth(token),
      data: { code: `x_${RUN}`, name_ar: 'محاولة' },
    })
    expect(post.status()).toBe(403)
    const patch = await request.patch(`/api/admin/academic-years/${yearId}`, {
      headers: auth(token),
      data: { is_active: true },
    })
    expect(patch.status()).toBe(403)
  })
}
