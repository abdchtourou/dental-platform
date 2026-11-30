/**
 * Students and support actions (Phase F4). Shapes come from the generated schema.
 * The API never sends passwords, card codes or document paths, and nothing here asks for them.
 */
import { api, unwrap, type Schemas } from './client'

export type EligibilityStatus = Schemas['StudentRow']['eligibility_status']

/** Fixed list from the API (openapi manual-credits → `reason` enum). */
export const MANUAL_CREDIT_REASONS = [
  'qr_unreadable',
  'damaged_card',
  'print_error',
] as const satisfies readonly Schemas['ManualCreditResult']['subscription']['manual_reason'][]
export type ManualCreditReason = (typeof MANUAL_CREDIT_REASONS)[number]

export const BOOKING_STATUSES = [
  'pending',
  'accepted',
  'done',
  'rejected',
  'cancelled',
  'expired',
] as const

export type StudentRow = Schemas['StudentRow']
export type StudentList = Schemas['StudentList']
export type StudentDetail = Schemas['StudentDetail']
export type Subscription = StudentDetail['subscriptions'][number]
export type StudentTask = Schemas['StudentTask']
export type TaskImage = Schemas['TaskImageRef']

export interface StudentFilters {
  q?: string
  status?: EligibilityStatus
  university_id?: number
}

export type ManualCreditResult = Schemas['ManualCreditResult']
export type ChangeUniversityResult = Schemas['ChangeUniversityResult']

export const studentKeys = {
  all: ['students'] as const,
  list: (filters: StudentFilters, page: number) => ['students', 'list', filters, page] as const,
  detail: (id: number) => ['students', 'detail', id] as const,
}

const studentPath = (id: number) => ({ path: { student: id } })

export async function listStudents(filters: StudentFilters, page: number): Promise<StudentList> {
  return unwrap(
    api.GET('/admin/students', {
      params: {
        query: {
          ...(filters.q ? { q: filters.q } : {}),
          ...(filters.status ? { status: filters.status } : {}),
          ...(filters.university_id ? { university_id: filters.university_id } : {}),
          page,
          page_size: 20,
        },
      },
    }),
  )
}

export async function getStudent(id: number): Promise<StudentDetail> {
  return unwrap(api.GET('/admin/students/{student}', { params: studentPath(id) }))
}

export async function grantManualCredit(
  id: number,
  body: { course_id: number; reason: ManualCreditReason; ticket_ref: string },
): Promise<ManualCreditResult> {
  return unwrap(
    api.POST('/admin/students/{student}/manual-credits', { params: studentPath(id), body }),
  )
}

export async function changeUniversity(
  id: number,
  universityId: number,
): Promise<ChangeUniversityResult> {
  return unwrap(
    api.POST('/admin/students/{student}/change-university', {
      params: studentPath(id),
      body: { university_id: universityId },
    }),
  )
}

export async function setCardVisibility(
  id: number,
  visible: boolean,
  reason: string | null,
): Promise<Schemas['CardVisibilityResult']> {
  return unwrap(
    api.POST('/admin/students/{student}/card-visibility', {
      params: studentPath(id),
      body: { visible, reason },
    }),
  )
}

/**
 * Removes one task photo (privacy or abuse). The server keeps an audit entry with the reason; the
 * photo file is deleted. A 404 means it was already removed.
 */
export async function removeTaskImage(
  id: number,
  reason: string,
): Promise<Schemas['TaskImageRemoved']> {
  return unwrap(
    // The contract takes the reason as a query parameter (backend_requests.md #33).
    api.DELETE('/admin/task-images/{taskImage}', {
      params: { path: { taskImage: id }, query: { reason } },
    }),
  )
}
