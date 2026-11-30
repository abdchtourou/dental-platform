/**
 * Panel users, own account and the dashboard (Phase F5). Shapes come from the generated schema. Passwords are only ever sent, never received, and the
 * callers never keep or show them after the request.
 */
import { api, unwrap, type Schemas } from './client'
import type { Role } from '@/stores/session'

export const ROLES: Role[] = ['super_admin', 'auditor', 'support']

/** Minimum password length of the API (admins.store, me/password). */
export const PASSWORD_MIN = 12

export type AdminRow = Schemas['Admin']
export type AdminList = Schemas['AdminList']

export interface AdminInput {
  full_name: string
  email: string
  role: Role
  password: string
}

export type AdminPatch = Partial<Pick<AdminRow, 'full_name' | 'role' | 'is_active'>>

export const adminKeys = {
  all: ['admins'] as const,
  list: (page: number) => ['admins', 'list', page] as const,
}

export async function listAdmins(page: number): Promise<AdminList> {
  return unwrap(api.GET('/admin/admins', { params: { query: { page, page_size: 50 } } }))
}

export async function createAdmin(body: AdminInput): Promise<AdminRow> {
  return unwrap(api.POST('/admin/admins', { body }))
}

export async function updateAdmin(id: number, body: AdminPatch): Promise<Schemas['AdminUpdated']> {
  return unwrap(api.PATCH('/admin/admins/{admin}', { params: { path: { admin: id } }, body }))
}

export async function resetAdminMfa(id: number, reason: string): Promise<Schemas['MfaReset']> {
  return unwrap(
    api.POST('/admin/admins/{admin}/mfa/reset', {
      params: { path: { admin: id } },
      body: { reason },
    }),
  )
}

/** Changes the caller's password; every other session of this admin is signed out. */
export async function changeOwnPassword(
  currentPassword: string,
  newPassword: string,
): Promise<Schemas['PasswordChanged']> {
  return unwrap(
    api.POST('/admin/me/password', {
      body: { current_password: currentPassword, new_password: newPassword },
    }),
  )
}

// ---- dashboard -----------------------------------------------------------------------------

export type NeedsActionItem = Schemas['NeedsActionItem']
export type NeedsActionKey = NeedsActionItem['key']
export type Dashboard = Schemas['Dashboard']

export const dashboardKeys = {
  all: ['dashboard'] as const,
  view: (universityId: number | null) => ['dashboard', universityId] as const,
}

export async function getDashboard(universityId: number | null): Promise<Dashboard> {
  return unwrap(
    api.GET('/admin/dashboard', {
      params: { query: universityId ? { university_id: universityId } : {} },
    }),
  )
}
