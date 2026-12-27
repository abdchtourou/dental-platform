import { api, unwrap } from './client'
import { IDEMPOTENCY_HEADER } from './idempotency'
import type { paths } from './schema'

/** Patient API calls. Where openapi.json describes an answer wrongly, the real shape is written here. */

export type PatientRegistration =
  paths['/patient/register']['post']['requestBody']['content']['application/json']
type PatientSession =
  paths['/patient/login']['post']['responses'][200]['content']['application/json']

export async function registerPatient(body: PatientRegistration): Promise<PatientSession> {
  return (await unwrap(api.POST('/patient/register', { body }))) as unknown as PatientSession
}

// ---- medical file ------------------------------------------------------------------------------

export interface MedicalCondition {
  id: number
  name: string
}
export type ProfileUpdate =
  paths['/app/v1/patient/profile']['put']['requestBody']['content']['application/json']

export async function fetchMedicalConditions(): Promise<MedicalCondition[]> {
  const { data } = await unwrap(api.GET('/app/v1/patient/medical-conditions'))
  return data as unknown as MedicalCondition[]
}

/** Replaces the whole file, so every field is sent each time. */
export async function updateProfile(body: ProfileUpdate) {
  return unwrap(api.PUT('/app/v1/patient/profile', { body }))
}

// ---- doctors -----------------------------------------------------------------------------------

export interface University {
  id: number
  name: string
  city: string
}
export interface DoctorFilters {
  cities: string[]
  universities: University[]
  treatments: string[]
}
/** `tasks` holds the first few only; `tasks_count` counts all that can be booked. */
export interface Doctor {
  id: number
  full_name: string
  university: University
  tasks: { id: number; task_name: string; seats_remaining: number }[]
  tasks_count: number
}
export interface DoctorTask {
  id: number
  task_name: string
  description: string | null
  seats_remaining: number
  images: { id: number; url: string }[]
}
export type DoctorDetail = Omit<Doctor, 'tasks'> & { tasks: DoctorTask[] }
export interface DoctorSearch {
  q?: string
  city?: string
  university_id?: number
  treatment?: string
}
export interface DoctorPage {
  data: Doctor[]
  meta: { page: number; total: number; last_page: number }
}

export async function fetchDoctorFilters(): Promise<DoctorFilters> {
  return (await unwrap(api.GET('/app/v1/patient/filters'))) as unknown as DoctorFilters
}

export async function fetchDoctors(search: DoctorSearch, page: number): Promise<DoctorPage> {
  const query = { ...search, page, page_size: 12 }
  return (await unwrap(api.GET('/app/v1/patient/doctors', { params: { query } }))) as DoctorPage
}

export async function fetchDoctor(id: number): Promise<DoctorDetail> {
  return (await unwrap(
    api.GET('/app/v1/patient/doctors/{student}', { params: { path: { student: id } } }),
  )) as unknown as DoctorDetail
}

// ---- bookings ----------------------------------------------------------------------------------

export type BookingStatus = 'pending' | 'accepted' | 'done' | 'rejected' | 'cancelled' | 'expired'
export interface PatientBooking {
  id: number
  status: BookingStatus
  task: { id: number; task_name: string }
  seconds_left: number | null
  rejection_reason: string | null
  cancelled_by: string | null
  cancellation_reason: string | null
  /** `phone` is null until the student accepts. */
  doctor: { id: number; full_name: string; university: string; city: string; phone: string | null }
  can_cancel: boolean
  can_report: boolean
}
export interface PatientBookings {
  items: PatientBooking[]
  cancellations: number
  cancellationLimit: number
  blockedUntil: string | null
}

/** Every booking, newest first: the list has no "next page" in the design. */
export async function fetchBookings(): Promise<PatientBookings> {
  const items: PatientBooking[] = []
  for (let page = 1; ; page++) {
    const { data, meta } = await unwrap(
      api.GET('/app/v1/patient/bookings', { params: { query: { page, page_size: 100 } } }),
    )
    items.push(...(data as unknown as PatientBooking[]))
    if (page >= meta.last_page) {
      return {
        items,
        cancellations: meta.cancellations_this_month,
        cancellationLimit: meta.cancellation_limit,
        blockedUntil: meta.booking_blocked_until,
      }
    }
  }
}

/** Repeating a request with the same key never books twice. */
export async function createBooking(taskId: number, key: string): Promise<void> {
  await unwrap(
    api.POST('/app/v1/patient/bookings', {
      body: { task_id: taskId },
      headers: { [IDEMPOTENCY_HEADER]: key },
    }),
  )
}

const booking = (id: number) => ({ params: { path: { booking: id } } })

/** Answers whether this cancellation used up the month's limit. */
export async function cancelBooking(id: number, reason: string): Promise<{ blocked: boolean }> {
  const answer = await unwrap(
    api.POST('/app/v1/patient/bookings/{booking}/cancel', { ...booking(id), body: { reason } }),
  )
  return { blocked: !!answer.booking_blocked_until }
}

export type ReportType =
  paths['/app/v1/patient/bookings/{booking}/report']['post']['requestBody']['content']['application/json']['type']

export async function reportBooking(id: number, type: ReportType, note: string): Promise<void> {
  await unwrap(
    api.POST('/app/v1/patient/bookings/{booking}/report', { ...booking(id), body: { type, note } }),
  )
}
