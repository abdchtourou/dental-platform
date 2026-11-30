/**
 * Academic years (backend product decision 2): data managed by the super admin. Requests keep sending
 * the year CODE as `academic_year`; answers add `academic_year_label` (the Arabic name). Every role can
 * read the list; POST / PATCH need `academic_years.manage`. There is no delete.
 */
import { api, unwrap, type Schemas } from './client'

export type AcademicYear = Schemas['AcademicYear']
export type AcademicYearCreate = Schemas['AcademicYearCreate']
export type AcademicYearUpdate = Schemas['AcademicYearUpdate']

/** The API's rule for a new code (immutable afterwards). */
export const YEAR_CODE_PATTERN = /^[a-z0-9_]+$/
export const YEAR_CODE_MAX = 20

export const academicYearKeys = {
  all: ['academic-years'] as const,
}

/** Every year, active or not, ordered by `sort_order`, with usage counts. */
export async function listAcademicYears(): Promise<AcademicYear[]> {
  const body = await unwrap(api.GET('/admin/academic-years'))
  return body.data
}

export async function createAcademicYear(body: AcademicYearCreate): Promise<AcademicYear> {
  return unwrap(api.POST('/admin/academic-years', { body }))
}

export async function updateAcademicYear(
  id: number,
  body: AcademicYearUpdate,
): Promise<AcademicYear> {
  return unwrap(
    api.PATCH('/admin/academic-years/{academicYear}', {
      params: { path: { academicYear: id } },
      body,
    }),
  )
}

/**
 * Options for a year select: the active years, plus the current value when it is inactive (an
 * existing course keeps showing its year; it just can't be picked for something new).
 */
export function yearOptions(
  years: readonly AcademicYear[],
  current?: string | null,
): { value: string; label: string }[] {
  return years
    .filter((y) => y.is_active || y.code === current)
    .map((y) => ({ value: y.code, label: y.name_ar }))
}

/** Only the fields that changed (PATCH). */
export function yearPatch(
  year: AcademicYear,
  next: { name_ar: string; sort_order: number; is_active: boolean },
): AcademicYearUpdate {
  const patch: AcademicYearUpdate = {}
  if (next.name_ar.trim() !== year.name_ar) patch.name_ar = next.name_ar.trim()
  if (next.sort_order !== year.sort_order) patch.sort_order = next.sort_order
  if (next.is_active !== year.is_active) patch.is_active = next.is_active
  return patch
}
