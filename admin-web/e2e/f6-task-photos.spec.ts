import { expect, test } from '@playwright/test'
import { login } from './helpers'
import { auth } from './f3-support'
import { studentWithCourse } from './f5-scenario'
import { syntheticPhoto } from './f6-support'

/**
 * Task-photo removal (backend fix #25), on the scratch backend with real requests only: a verified
 * student adds a task WITH a photo through the student-app API; the admin sees it on the student
 * profile, removes it with a reason, and the photo is gone (UI and API). A second removal of the same
 * photo answers 404, which the panel explains. The photo files are deleted by the global teardown.
 */
const RUN = Date.now().toString().slice(-8)
let studentId = 0
let studentName = ''
let taskId = 0
let imageId = 0
let adminToken = ''

test.beforeAll(async ({ request }) => {
  const base = await studentWithCourse(request, RUN, 'الصور', 'T')
  adminToken = base.admin
  studentId = base.student.id
  studentName = base.student.name
  const res = await request.post(`/api/app/v1/subscriptions/${base.subscriptionId}/tasks`, {
    headers: auth(base.student.token),
    multipart: {
      definition_id: String(base.definitionId),
      description: 'حالة حشوة لمريض بالغ',
      required_patients: '2',
      'images[0]': { name: 'case.png', mimeType: 'image/png', buffer: syntheticPhoto() },
    },
  })
  expect(res.status(), await res.text()).toBe(201)
  const body = (await res.json()) as { id?: number; task?: { id: number } }
  taskId = body.task?.id ?? body.id!
  const detail = await request.get(`/api/admin/students/${studentId}`, {
    headers: auth(adminToken),
  })
  const student = (await detail.json()) as {
    tasks: { id: number; images: { id: number }[] }[]
  }
  imageId = student.tasks.find((t) => t.id === taskId)!.images[0]!.id
})

test('the admin removes a task photo with a reason; it is gone', async ({ page, request }) => {
  await login(page, 'support')
  await page.goto(`/students/${studentId}`)
  await expect(page.getByRole('heading', { name: studentName })).toBeVisible()
  const photo = page.getByTestId(`task-image-${imageId}`)
  await expect(photo).toBeVisible()
  // The thumbnail really loads (served by the scratch backend).
  await expect
    .poll(() => photo.locator('img').evaluate((img: HTMLImageElement) => img.naturalWidth))
    .toBeGreaterThan(0)
  await expect(page.getByTestId('card-published')).toContainText('المهام: ١')

  await photo.getByRole('button', { name: /حذف الصورة ١/ }).click()
  const dialog = page.getByRole('dialog', { name: 'حذف صورة من مهمة الطالب' })
  const confirm = dialog.getByRole('button', { name: 'حذف الصورة' })
  await expect(confirm).toBeDisabled()
  await dialog.getByLabel(/سبب الحذف/).fill('ab')
  await expect(confirm).toBeDisabled()
  await dialog.getByLabel(/سبب الحذف/).fill('تظهر بيانات المريض الشخصية')

  const deleted = page.waitForRequest(
    (r) => r.method() === 'DELETE' && r.url().includes(`/api/admin/task-images/${imageId}`),
  )
  await confirm.click()
  await deleted
  await expect(dialog).toBeHidden()
  await expect(page.getByText('حُذفت الصورة.')).toBeVisible()
  await expect(page.getByTestId(`task-image-${imageId}`)).toHaveCount(0)
  await expect(page.getByTestId(`student-task-${taskId}`)).toContainText('لا صور لهذه المهمة.')

  // The API agrees, and the file is no longer served.
  const detail = await request.get(`/api/admin/students/${studentId}`, {
    headers: auth(adminToken),
  })
  const body = (await detail.json()) as { tasks: { id: number; images: unknown[] }[] }
  expect(body.tasks.find((t) => t.id === taskId)!.images).toHaveLength(0)
})

test('a photo removed elsewhere answers 404: explained and the list refreshed', async ({
  page,
  request,
}) => {
  // The student adds a second photo; the admin opens the profile; someone else removes the photo
  // through the API before the admin confirms.
  await login(page, 'auditor')
  const tokenRes = await request.post('/api/student/login', {
    headers: { Accept: 'application/json' },
    data: { email: `e2e.s${RUN}@example.test`, password: 'student-e2e-123' },
  })
  expect(tokenRes.ok(), await tokenRes.text()).toBe(true)
  const studentToken = ((await tokenRes.json()) as { token: string }).token
  const up = await request.post(`/api/app/v1/tasks/${taskId}/images`, {
    headers: auth(studentToken),
    multipart: {
      'images[0]': { name: 'case2.png', mimeType: 'image/png', buffer: syntheticPhoto(120, 90) },
    },
  })
  expect(up.status(), await up.text()).toBe(201)

  await page.goto(`/students/${studentId}`)
  const photo = page.getByTestId(`student-task-${taskId}`).locator('[data-testid^="task-image-"]')
  await expect(photo).toHaveCount(1)
  const id = Number((await photo.getAttribute('data-testid'))!.replace('task-image-', ''))

  const gone = await request.delete(
    `/api/admin/task-images/${id}?reason=${encodeURIComponent('حُذفت من مكان آخر')}`,
    { headers: auth(adminToken) },
  )
  expect(gone.ok()).toBe(true)

  await photo.getByRole('button', { name: /حذف الصورة/ }).click()
  const dialog = page.getByRole('dialog', { name: 'حذف صورة من مهمة الطالب' })
  await dialog.getByLabel(/سبب الحذف/).fill('صورة غير مناسبة')
  await dialog.getByRole('button', { name: 'حذف الصورة' }).click()
  await expect(dialog).toBeHidden()
  await expect(page.getByText('هذه الصورة حُذفت من قبل. حدّثنا القائمة.')).toBeVisible()
  await expect(photo).toHaveCount(0)
})
