/**
 * Patients and patient reports (Phase F5). Shapes come from the generated schema. Read-only for bookings: no call here (or anywhere in the app) cancels, deletes
 * or edits a booking. Report actions work at account level (warn, hide the student's card, close).
 *
 * Privacy: patient names, phones, conditions and report texts are sensitive. They are never logged or
 * put in the page URL by the callers.
 */
import { api, unwrap, type Schemas } from './client'

export type BookingStatus = NonNullable<Schemas['PatientRow']['last_booking_status']>

export type PatientStats = Schemas['PatientStats']
export type PatientRow = Schemas['PatientRow']
export type PatientList = Schemas['PatientList']

export const REPORT_TYPES = [
  'student_unreachable',
  'student_no_show',
  'inappropriate_behavior',
  'other',
] as const

export const REPORT_ACTIONS = ['WARN', 'HIDE_CARD', 'CLOSE'] as const
export type ReportAction = Schemas['ReportDetail']['actions'][number]['action']
export type ReportStatus = Schemas['ReportRow']['status']

export type ReportRow = Schemas['ReportRow']
export type ReportList = Schemas['ReportList']
export type ReportDetail = Schemas['ReportDetail']

export type ReportFilter = 'all' | ReportStatus

export const patientKeys = {
  stats: ['patients', 'stats'] as const,
  list: (q: string, page: number) => ['patients', 'list', q, page] as const,
  reportsAll: ['reports'] as const,
  reports: (status: ReportFilter, page: number) => ['reports', 'list', status, page] as const,
  report: (id: number) => ['reports', 'detail', id] as const,
}

export async function getPatientStats(): Promise<PatientStats> {
  return unwrap(api.GET('/admin/patients/stats'))
}

export async function listPatients(q: string, page: number): Promise<PatientList> {
  return unwrap(
    api.GET('/admin/patients', {
      params: { query: { ...(q ? { q } : {}), page, page_size: 10 } },
    }),
  )
}

export async function listReports(status: ReportFilter, page: number): Promise<ReportList> {
  return unwrap(
    api.GET('/admin/reports', {
      params: { query: { ...(status === 'all' ? {} : { status }), page, page_size: 5 } },
    }),
  )
}

export async function getReport(id: number): Promise<ReportDetail> {
  return unwrap(api.GET('/admin/reports/{report}', { params: { path: { report: id } } }))
}

export async function actOnReport(id: number, action: ReportAction): Promise<ReportDetail> {
  return unwrap(
    api.POST('/admin/reports/{report}/actions', {
      params: { path: { report: id } },
      body: { action },
    }),
  )
}
