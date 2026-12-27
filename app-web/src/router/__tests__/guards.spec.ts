import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { guard, router } from '../index'
import { SESSION_STORAGE_KEY, useSessionStore } from '@/stores/session'
import { ApiError, networkError } from '@/api/errors'
import type { AppRole } from '@/api/roles'

function signIn(role: AppRole) {
  localStorage.setItem(SESSION_STORAGE_KEY, JSON.stringify({ role, token: 't' }))
  setActivePinia(createPinia())
  const session = useSessionStore()
  return { session, fetchProfile: vi.spyOn(session, 'fetchProfile').mockResolvedValue() }
}
const open = (path: string) => guard(router.resolve(path) as Parameters<typeof guard>[0])

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
})

describe('route guard', () => {
  it('sends a visitor to the sign-in of the role that owns the page, and back afterwards', async () => {
    expect(await open('/patient/bookings')).toEqual({
      name: 'login',
      params: { role: 'patient' },
      query: { redirect: '/patient/bookings' },
    })
  })

  it('keeps each role out of the other role', async () => {
    signIn('student')
    expect(await open('/patient/doctors')).toEqual({ name: 'student-home' })
    signIn('patient')
    expect(await open('/student/tasks')).toEqual({ name: 'patient-doctors' })
  })

  it('sends a signed-in user from the welcome and sign-in pages to their home', async () => {
    signIn('patient')
    expect(await open('/')).toEqual({ name: 'patient-doctors' })
    expect(await open('/student/login')).toEqual({ name: 'patient-doctors' })
  })

  it('clears an expired session and asks to sign in again', async () => {
    const { session, fetchProfile } = signIn('student')
    fetchProfile.mockRejectedValue(new ApiError({ status: 401, code: 'x', message: '' }))
    expect(await open('/student/tasks')).toMatchObject({
      name: 'login',
      query: { reason: 'expired', redirect: '/student/tasks' },
    })
    expect(session.isAuthenticated).toBe(false)
    expect(localStorage.getItem(SESSION_STORAGE_KEY)).toBeNull()
  })

  it('keeps the session when only the network failed', async () => {
    const { session, fetchProfile } = signIn('student')
    fetchProfile.mockRejectedValue(networkError())
    expect(await open('/student/tasks')).toBe(true)
    expect(session.isAuthenticated).toBe(true)
  })

  it('ignores a corrupted stored session', () => {
    localStorage.setItem(SESSION_STORAGE_KEY, '{"role":"admin","token":"t"}')
    setActivePinia(createPinia())
    expect(useSessionStore().isAuthenticated).toBe(false)
  })

  it('asks a patient for the medical file before anything else', async () => {
    const { session } = signIn('patient')
    const patient = { id: 1, medical_profile_completed: false } as typeof session.patient
    session.patient = patient
    expect(await open('/patient/bookings')).toEqual({ name: 'patient-file' })
    expect(await open('/patient/medical-file')).toBe(true)
    expect(await open('/patient/privacy')).toBe(true)
    session.patient = { ...patient!, medical_profile_completed: true }
    expect(await open('/patient/bookings')).toBe(true)
  })
})
