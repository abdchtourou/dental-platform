import { api, unwrap } from './client'
import { deviceId } from '@/lib/deviceId'
import { shrinkImage } from '@/lib/shrinkImage'
import type { paths } from './schema'

/** Student API calls. Where openapi.json describes an answer wrongly, the real shape is written here. */

type Body<P extends keyof paths> = paths[P] extends {
  post: { requestBody: { content: { 'application/json': infer B } } }
}
  ? B
  : never
export type StudentRegistration = Body<'/student/register'>
type StudentSession =
  paths['/student/login']['post']['responses'][200]['content']['application/json']

/** openapi.json marks every field of this answer optional; the server sends the same as for a login. */
export async function registerStudent(body: StudentRegistration): Promise<StudentSession> {
  return (await unwrap(api.POST('/student/register', { body }))) as StudentSession
}

export async function fetchAcademicYears() {
  return (await unwrap(api.GET('/app/v1/academic-years'))).data
}

export async function fetchUniversities() {
  return (await unwrap(api.GET('/app/v1/universities'))).data
}

export async function fetchVerification() {
  return unwrap(api.GET('/app/v1/verification'))
}

export type DocumentType = 'university_card' | 'registration_slip'

/** The server's limits (backend/config/verifications.php), checked before the upload. */
export const DOCUMENT_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf']
export const DOCUMENT_MAX_BYTES = 5120 * 1024
/** Photos are sent no larger than this: still readable, quick on a phone, and under PHP's default 2 MB. */
const DOCUMENT_PHOTO_SIDE = 2400
const DOCUMENT_PHOTO_BYTES = 2000 * 1024

export async function uploadDocument(documentType: DocumentType, file: File): Promise<void> {
  const photo = file.type.startsWith('image/')
    ? await shrinkImage(file, DOCUMENT_PHOTO_SIDE, DOCUMENT_PHOTO_BYTES)
    : null
  const form = new FormData()
  form.append('document_type', documentType)
  form.append('document', photo ?? file)
  await unwrap(
    api.POST('/app/v1/verification', {
      body: { document_type: documentType, document: '' },
      bodySerializer: () => form,
    }),
  )
}

/** Verified students only (403 otherwise). */
export async function fetchSubscriptions() {
  return (await unwrap(api.GET('/app/v1/subscriptions'))).data ?? []
}

/** Courses of the student's university and year. Verified students only (403 otherwise). */
export async function fetchAvailableCourses() {
  return (await unwrap(api.GET('/app/v1/courses/available'))).data as unknown as AvailableCourse[]
}
/** `waiting_patients`: null means some, but fewer than five. */
export interface AvailableCourse {
  id: number
  name: string
  academic_year_label: string | null
  description: string | null
  templates: TaskTemplate[]
  waiting_patients: number | null
  already_picked: boolean
}

/** The free course of the running term. Answered before verification too. */
export function fetchFreeCourse() {
  return unwrap(api.GET('/app/v1/free-course'))
}

/** Chooses it, or changes it before its first task. Safe to send twice. Answers the subscription id. */
export async function chooseFreeCourse(courseId: number): Promise<number> {
  const subscription = (await unwrap(
    api.PUT('/app/v1/free-course', { body: { course_id: courseId } }),
  )) as unknown as { id: number }
  return subscription.id
}

// ---- card activation ---------------------------------------------------------------------------

/** Scanned (serial and secret code) or typed (the code printed under the scratch layer). */
export type Card =
  { method: 'qr'; serial: string; code: string } | { method: 'manual'; code: string }

export interface CheckedCard {
  serial: string
  course_count: number
  /** The free course, when the card is complete only with it. */
  free_course_id: number | null
}

/**
 * What a card opens. It stays unused. Every failure carries a code (USED_ALREADY, UNIVERSITY_WRONG …) and
 * an Arabic message.
 */
export async function checkCard(card: Card): Promise<CheckedCard> {
  return (await unwrap(
    api.POST('/app/v1/activations/check', { body: { ...card, device_id: deviceId() } }),
  )) as unknown as CheckedCard
}

/** Uses the card: opens exactly its number of courses. Answers their subscription ids. */
export async function activateCard(card: Card, courseIds: number[]): Promise<number[]> {
  const { credits } = (await unwrap(
    api.POST('/app/v1/activations', {
      body: { ...card, device_id: deviceId(), course_ids: courseIds },
    }),
  )) as unknown as { credits: { subscription_id: number }[] }
  return credits.map((c) => c.subscription_id)
}

// ---- subscriptions and tasks -------------------------------------------------------------------

/** A course opened for the student. A credit given by an admin has no course until the student picks one. */
export type Subscription = Required<
  Omit<Awaited<ReturnType<typeof fetchSubscriptions>>[number], 'course' | 'state'>
> & {
  course: { id: number; name: string; academic_year_label: string | null } | null
  state: 'unassigned' | 'active' | 'held' | 'expired' | 'completed'
}

export interface TaskImage {
  id: number
  url: string
}
export interface StudentTask {
  id: number
  definition_id: number
  task_name: string
  description: string
  required_patients: number
  max_patients: number
  filled_patients: number
  pending_count: number
  seats_remaining: number
  status: 'open' | 'closed'
  images: TaskImage[]
}
export interface TaskTemplate {
  id: number
  task_name: string
  patients_per_task: number
  waiting_patients: number | null
}
export type SubscriptionDetail = Subscription & {
  tasks: StudentTask[]
  /** Tasks of the course that the student has not filled in yet. */
  available_templates: TaskTemplate[]
}

export async function fetchSubscription(id: number): Promise<SubscriptionDetail> {
  return (await unwrap(
    api.GET('/app/v1/subscriptions/{subscription}', { params: { path: { subscription: id } } }),
  )) as unknown as SubscriptionDetail
}

export async function pickCourse(subscriptionId: number, courseId: number): Promise<void> {
  await unwrap(
    api.POST('/app/v1/subscriptions/{subscription}/course', {
      params: { path: { subscription: subscriptionId } },
      body: { course_id: courseId },
    }),
  )
}

/** The server's limits (backend/config/tasks.php). */
export const TASK_DESCRIPTION_MIN = 10
export const TASK_DESCRIPTION_MAX = 1000
export const TASK_IMAGES_MAX = 5
export const TASK_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp']
export const TASK_IMAGE_MAX_BYTES = 3072 * 1024

export interface TaskInput {
  description: string
  required_patients: number
}

export async function createTask(
  subscriptionId: number,
  definitionId: number,
  input: TaskInput,
  images: File[],
): Promise<void> {
  const form = new FormData()
  form.append('definition_id', String(definitionId))
  form.append('description', input.description)
  form.append('required_patients', String(input.required_patients))
  for (const image of images) form.append('images[]', image)
  await unwrap(
    api.POST('/app/v1/subscriptions/{subscription}/tasks', {
      params: { path: { subscription: subscriptionId } },
      body: { definition_id: definitionId, ...input },
      bodySerializer: () => form,
    }),
  )
}

export async function updateTask(id: number, input: TaskInput): Promise<void> {
  await unwrap(api.PATCH('/app/v1/tasks/{task}', { params: { path: { task: id } }, body: input }))
}

export async function addTaskImages(id: number, images: File[]): Promise<void> {
  const form = new FormData()
  for (const image of images) form.append('images[]', image)
  await unwrap(
    api.POST('/app/v1/tasks/{task}/images', {
      params: { path: { task: id } },
      body: { images: [] },
      bodySerializer: () => form,
    }),
  )
}

export async function deleteTaskImage(id: number, imageId: number): Promise<void> {
  await unwrap(
    api.DELETE('/app/v1/tasks/{task}/images/{image}', {
      params: { path: { task: id, image: imageId } },
    }),
  )
}

// ---- bookings ----------------------------------------------------------------------------------

export type BookingStatus = 'pending' | 'accepted' | 'done' | 'rejected' | 'cancelled' | 'expired'
type BookingPage = paths['/app/v1/bookings']['get']['responses'][200]['content']['application/json']
export type Booking = NonNullable<BookingPage['data']>[number]
export interface BookingList {
  items: Booking[]
  counts: Record<BookingStatus, number>
}

/** Every booking in one status: the lists have no "next page" in the design. */
export async function fetchBookings(status: BookingStatus): Promise<BookingList> {
  const items: Booking[] = []
  for (let page = 1; ; page++) {
    const answer = (await unwrap(
      api.GET('/app/v1/bookings', { params: { query: { status, page, page_size: 100 } } }),
    )) as Required<BookingPage>
    items.push(...answer.data)
    if (page >= (answer.meta.last_page ?? 1)) {
      return { items, counts: answer.meta.counts as Record<BookingStatus, number> }
    }
  }
}

const booking = (id: number) => ({ params: { path: { booking: id } } })
export async function acceptBooking(id: number): Promise<void> {
  await unwrap(api.POST('/app/v1/bookings/{booking}/accept', booking(id)))
}
export async function rejectBooking(id: number, reason: string): Promise<void> {
  await unwrap(api.POST('/app/v1/bookings/{booking}/reject', { ...booking(id), body: { reason } }))
}
export async function completeBooking(id: number): Promise<void> {
  await unwrap(api.POST('/app/v1/bookings/{booking}/complete', booking(id)))
}
