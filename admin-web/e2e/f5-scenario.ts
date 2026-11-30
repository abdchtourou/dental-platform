import { expect, type APIRequestContext } from '@playwright/test'
import { USERS } from './helpers'
import {
  TINY_PNG,
  adminToken,
  auth,
  registerStudent,
  uploadDocument,
  type TestStudent,
} from './f3-support'
import { createCourse, createOffice, createTier, createUniversity, prefixFor } from './f4-support'

/**
 * The F5 scenario, built only through the real app APIs on the scratch backend:
 *  - a university with a course (and its task definition), a tier and a prepaid office; a batch is
 *    created, exported (the one-time CSV is read in memory for ONE code, never written or logged) and
 *    delivered;
 *  - a student registers, uploads a document, is approved, activates a card with the real code, picks
 *    the course and adds a task (2 patients);
 *  - two patients register and complete the medical form; patient A books the task, the student
 *    accepts, and A files a report; patient B books and cancels three times this month (3/3, blocked).
 */

const JSON_HEADERS = { Accept: 'application/json' }
export const SCENARIO_BATCH = 5
export const PER_CARD = 90_000 // tier price 100,000 − commission 10,000

export interface TestPatient {
  id: number
  name: string
  token: string
}

export interface Scenario {
  run: string
  universityId: number
  universityName: string
  student: TestStudent
  taskId: number
  reportedPatient: TestPatient
  cancellingPatient: TestPatient
  bookingId: number
  reportId: number
  conditionNames: string[]
}

async function ok<T>(
  res: Awaited<ReturnType<APIRequestContext['post']>>,
  label: string,
): Promise<T> {
  expect(res.ok(), `${label}: ${res.status()} ${await res.text()}`).toBe(true)
  return (await res.json()) as T
}

export async function registerPatient(
  request: APIRequestContext,
  name: string,
  tag: string,
): Promise<TestPatient> {
  const body = await ok<{ patient: { id: number }; token: string }>(
    await request.post('/api/patient/register', {
      headers: JSON_HEADERS,
      data: {
        full_name: name,
        age: 34,
        gender: 'female',
        phone: `0955${tag.replace(/\D/g, '').slice(-6).padStart(6, '0')}`,
        email: `e2e.patient.${tag}@example.test`,
        password: 'patient-e2e-123',
        city: 'دمشق',
      },
    }),
    'patient register',
  )
  return { id: body.patient.id, name, token: body.token }
}

/** Completes the medical form (required before booking) with the given conditions. */
export async function completeMedicalForm(
  request: APIRequestContext,
  patient: TestPatient,
  conditionIds: number[],
) {
  await ok(
    await request.put('/api/app/v1/patient/profile', {
      headers: auth(patient.token),
      data: {
        full_name: patient.name,
        age: 34,
        gender: 'female',
        phone: '0955000000',
        city: 'دمشق',
        condition_ids: conditionIds,
        other_conditions_note: null,
      },
    }),
    'medical form',
  )
}

export async function book(request: APIRequestContext, patient: TestPatient, taskId: number) {
  const res = await request.post('/api/app/v1/patient/bookings', {
    headers: auth(patient.token),
    data: { task_id: taskId },
  })
  return (await ok<{ id: number }>(res, 'book')).id
}

export async function fileReport(
  request: APIRequestContext,
  patient: TestPatient,
  bookingId: number,
  note: string,
) {
  const res = await request.post(`/api/app/v1/patient/bookings/${bookingId}/report`, {
    headers: auth(patient.token),
    data: { type: 'student_unreachable', note },
  })
  return (await ok<{ id: number }>(res, 'report')).id
}

export interface StudentWithCourse {
  admin: string
  universityId: number
  universityName: string
  student: TestStudent
  subscriptionId: number
  definitionId: number
}

/**
 * A university (course, tier, prepaid office, a delivered batch) and a verified student who activated
 * one card with its real code and picked the course: everything a task needs. Real app APIs only.
 */
export async function studentWithCourse(
  request: APIRequestContext,
  run: string,
  label = 'المرضى',
  lead = 'P',
): Promise<StudentWithCourse> {
  const admin = await adminToken(request, USERS.super_admin)
  const universityName = `جامعة ${label} ${run}`
  const uni = await createUniversity(request, admin, universityName, prefixFor(lead, run))
  const course = await createCourse(request, admin, uni.id, 'مداواة الأسنان')
  const tier = await createTier(request, admin, uni.id)
  const office = await createOffice(request, admin, uni.id, `مكتب ${label} ${run}`)

  // Batch → export (one code kept in memory) → deliver.
  const batch = await ok<{ id: number }>(
    await request.post('/api/admin/batches', {
      headers: { ...auth(admin), 'Idempotency-Key': `e2e-swc-${run}` },
      data: { university_id: uni.id, tier_id: tier.id, quantity: SCENARIO_BATCH },
    }),
    'batch',
  )
  const exp = await ok<{ download_url: string }>(
    await request.post(`/api/admin/batches/${batch.id}/export`, {
      headers: auth(admin),
      data: { format: 'CSV' },
    }),
    'export',
  )
  const csv = await (await request.get(exp.download_url)).text()
  const [serial, code] = csv.trim().split(/\r?\n/)[1]!.split(',')
  await ok(
    await request.post(`/api/admin/batches/${batch.id}/deliver`, {
      headers: auth(admin),
      data: { office_id: office.id },
    }),
    'deliver',
  )

  // Student: register, verify, activate, pick the course.
  const student = await registerStudent(request, uni.id, `طالبة ${label} ${run}`, `s${run}`)
  const requestId = await uploadDocument(request, student, {
    name: 'id.png',
    mimeType: 'image/png',
    buffer: TINY_PNG,
  })
  await ok(
    await request.post(`/api/admin/verifications/${requestId}/decision`, {
      headers: auth(admin),
      data: { decision: 'approved' },
    }),
    'approve',
  )
  const activation = await ok<{ credits: { subscription_id?: number; id?: number }[] }>(
    await request.post('/api/app/v1/activations', {
      headers: auth(student.token),
      data: { serial, code, method: 'qr', device_id: `e2e-${run}` },
    }),
    'activation',
  )
  const subscriptionId = activation.credits[0]!.subscription_id ?? activation.credits[0]!.id!
  await ok(
    await request.post(`/api/app/v1/subscriptions/${subscriptionId}/course`, {
      headers: auth(student.token),
      data: { course_id: course.id },
    }),
    'pick course',
  )
  const courses = await ok<{ id: number; task_definitions: { id: number }[] }[]>(
    await request.get(`/api/admin/universities/${uni.id}/courses`, { headers: auth(admin) }),
    'courses',
  )
  const definitionId = courses.find((c) => c.id === course.id)!.task_definitions[0]!.id
  return { admin, universityId: uni.id, universityName, student, subscriptionId, definitionId }
}

export async function buildScenario(request: APIRequestContext): Promise<Scenario> {
  const run = Date.now().toString().slice(-8)
  const base = await studentWithCourse(request, run)
  const { student, subscriptionId, definitionId, universityName } = base
  const uni = { id: base.universityId }
  const task = await ok<{ id: number }>(
    await request.post(`/api/app/v1/subscriptions/${subscriptionId}/tasks`, {
      headers: auth(student.token),
      data: {
        definition_id: definitionId,
        description: 'حالة حشوة لمريض بالغ',
        required_patients: 2,
      },
    }),
    'task',
  )

  // Patients: medical form, bookings, a report, three cancellations.
  const reportedPatient = await registerPatient(request, `مريضة البلاغ ${run}`, `a${run}`)
  const cancellingPatient = await registerPatient(request, `مريضة الإلغاءات ${run}`, `b${run}`)
  const conditions = await ok<
    { id: number; name: string }[] | { data: { id: number; name: string }[] }
  >(
    await request.get('/api/app/v1/patient/medical-conditions', {
      headers: auth(reportedPatient.token),
    }),
    'conditions',
  )
  const list = Array.isArray(conditions) ? conditions : conditions.data
  const chosen = list.slice(0, 2)
  await completeMedicalForm(
    request,
    reportedPatient,
    chosen.map((c) => c.id),
  )
  await completeMedicalForm(request, cancellingPatient, [])

  const bookingId = await book(request, reportedPatient, task.id)
  await ok(
    await request.post(`/api/app/v1/bookings/${bookingId}/accept`, {
      headers: auth(student.token),
    }),
    'accept',
  )
  const reportId = await fileReport(
    request,
    reportedPatient,
    bookingId,
    'قبل الحجز ولم يرد الطالب على ٣ اتصالات.',
  )

  for (let i = 0; i < 3; i++) {
    const id = await book(request, cancellingPatient, task.id)
    await ok(
      await request.post(`/api/app/v1/patient/bookings/${id}/cancel`, {
        headers: auth(cancellingPatient.token),
        data: { reason: 'تغيّر موعد سفري' },
      }),
      'cancel',
    )
  }

  return {
    run,
    universityId: uni.id,
    universityName,
    student,
    taskId: task.id,
    reportedPatient,
    cancellingPatient,
    bookingId,
    reportId,
    conditionNames: chosen.map((c) => c.name),
  }
}
