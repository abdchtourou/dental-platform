/**
 * Universities, courses, card tiers and offices (Phase F1). Every shape comes from the generated
 * schema (docs/openapi.json, `npm run api:types`).
 */
import { api, unwrap, type Schemas } from './client'
import type { PageMeta } from '@/components/ui/DataTable.vue'

export type Journey = Schemas['Journey']
export type JourneyStepKey = Schemas['JourneyStep']['key']
export type UniversityStatus = Journey['status']
export type University = Schemas['University']
export type UniversityRecord = Schemas['UniversityRecord']
export type TaskDefinition = Schemas['TaskDefinition']
export type Course = Schemas['Course']
export type CardTier = Schemas['CardTier']
export type DealType = Schemas['Office']['deal_type']
export type Office = Schemas['Office']
export type BatchStage = Schemas['BatchRow']['stage']
export type BatchRow = Schemas['BatchRow']
export type BatchList = Schemas['BatchList']
export type BatchFilter = keyof BatchList['counts']

export interface Paginated<T> {
  data: T[]
  meta: PageMeta
}

export const catalogKeys = {
  universities: (page: number) => ['universities', 'list', page] as const,
  allUniversities: ['universities', 'all'] as const,
  university: (id: number) => ['universities', 'detail', id] as const,
  courses: (id: number) => ['universities', id, 'courses'] as const,
  tiers: (id: number) => ['universities', id, 'tiers'] as const,
  offices: (id: number) => ['universities', id, 'offices'] as const,
  batches: (id: number) => ['batches', 'university', id] as const,
}

const path = (id: number) => ({ params: { path: { university: id } } })

export async function listUniversities(page = 1, pageSize = 20): Promise<Paginated<University>> {
  return unwrap(
    api.GET('/admin/universities', { params: { query: { page, page_size: pageSize } } }),
  )
}

export async function getUniversity(id: number): Promise<University> {
  return unwrap(api.GET('/admin/universities/{university}', path(id)))
}

export interface UniversityInput {
  name: string
  city: string
  prefix: string
}

export async function createUniversity(body: UniversityInput): Promise<UniversityRecord> {
  return unwrap(api.POST('/admin/universities', { body }))
}

export interface UniversitySettingsInput {
  prefix?: string
  default_validity_days?: number
  accepts_activation?: boolean
}

export async function updateUniversity(
  id: number,
  body: UniversitySettingsInput,
): Promise<UniversityRecord> {
  return unwrap(api.PATCH('/admin/universities/{university}', { ...path(id), body }))
}

export async function listCourses(id: number): Promise<Course[]> {
  return unwrap(api.GET('/admin/universities/{university}/courses', path(id)))
}

export interface TaskInput {
  id?: number
  task_name: string
  patients_per_task: number
}

export async function createCourse(
  universityId: number,
  body: { name: string; academic_year: string; tasks: TaskInput[] },
): Promise<Course> {
  return unwrap(
    api.POST('/admin/universities/{university}/courses', { ...path(universityId), body }),
  )
}

/** Tasks, and the academic year while no subscription uses the course (409 `course_in_use`). */
export async function updateCourse(
  courseId: number,
  body: { tasks: TaskInput[]; academic_year?: string },
): Promise<Course> {
  return unwrap(
    api.PUT('/admin/courses/{course}', { params: { path: { course: courseId } }, body }),
  )
}

export async function listTiers(id: number): Promise<CardTier[]> {
  return unwrap(api.GET('/admin/universities/{university}/tiers', path(id)))
}

export interface TierInput {
  name: string
  course_count: number
  price: number
  office_commission: number
  validity_days: number
}

export async function createTier(universityId: number, body: TierInput): Promise<CardTier> {
  return unwrap(api.POST('/admin/universities/{university}/tiers', { ...path(universityId), body }))
}

export async function listOffices(id: number): Promise<Office[]> {
  return unwrap(api.GET('/admin/universities/{university}/offices', path(id)))
}

export async function createOffice(
  universityId: number,
  body: { name: string; deal_type: DealType },
): Promise<Schemas['OfficeRecord']> {
  return unwrap(
    api.POST('/admin/universities/{university}/offices', { ...path(universityId), body }),
  )
}

export async function listUniversityBatches(id: number): Promise<BatchList> {
  return unwrap(
    api.GET('/admin/batches', { params: { query: { university_id: id, page_size: 100 } } }),
  )
}
