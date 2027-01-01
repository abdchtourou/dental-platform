import type { APIRequestContext } from '@playwright/test'
import { USERS } from './helpers'
import { adminToken, auth } from './f3-support'

/**
 * Every route of the app with real ids from the scratch backend (detail routes open a drawer or a
 * profile). Used by the F6 overflow and accessibility sweeps.
 */
export interface AppRoute {
  name: string
  path: string
  /** Signed-out pages (login). */
  public?: boolean
}

async function first<T>(
  request: APIRequestContext,
  token: string,
  path: string,
): Promise<T | null> {
  const res = await request.get(`/api${path}`, { headers: auth(token) })
  if (!res.ok()) return null
  const body = (await res.json()) as { data?: T[] } | T[]
  const list = Array.isArray(body) ? body : (body.data ?? [])
  return list[0] ?? null
}

export async function appRoutes(request: APIRequestContext): Promise<AppRoute[]> {
  const token = await adminToken(request, USERS.super_admin)
  const uni = await first<{ id: number }>(request, token, '/admin/universities?page_size=1')
  const batch = await first<{ id: number }>(request, token, '/admin/batches?page_size=1')
  const office = await first<{ id: number }>(request, token, '/admin/offices?page_size=1')
  const student = await first<{ id: number }>(request, token, '/admin/students?page_size=1')
  const report = await first<{ id: number }>(request, token, '/admin/reports?page_size=1')
  const card = await first<{ serial_from: string }>(request, token, '/admin/batches?page_size=1')
  const routes: AppRoute[] = [
    { name: 'login', path: '/login', public: true },
    { name: 'home', path: '/home' },
    { name: 'universities', path: '/universities' },
    { name: 'academic-years', path: '/academic-years' },
    { name: 'terms', path: '/terms' },
    { name: 'batches', path: '/batches' },
    { name: 'print-cards', path: '/cards/print' },
    { name: 'card-lookup', path: '/cards/lookup' },
    { name: 'offices', path: '/offices' },
    { name: 'verifications', path: '/verifications' },
    { name: 'students', path: '/students' },
    { name: 'patients', path: '/patients' },
    { name: 'activation-log', path: '/activation-log' },
    { name: 'admins', path: '/admins' },
    { name: 'account', path: '/account' },
    { name: 'forbidden', path: '/403' },
    { name: 'not-found', path: '/no-such-page' },
  ]
  if (uni) {
    for (const tab of ['courses', 'tiers', 'batches', 'settings'])
      routes.push({ name: `university-${tab}`, path: `/universities/${uni.id}/${tab}` })
  }
  if (batch) routes.push({ name: 'batch-drawer', path: `/batches/${batch.id}` })
  if (card) routes.push({ name: 'card-result', path: `/cards/lookup?q=${card.serial_from}` })
  if (office) routes.push({ name: 'office-statement', path: `/offices/${office.id}` })
  if (student) routes.push({ name: 'student-profile', path: `/students/${student.id}` })
  if (report) routes.push({ name: 'report-drawer', path: `/patients/${report.id}` })
  return routes
}
