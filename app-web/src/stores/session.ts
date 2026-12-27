import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { api, unwrap, type Credentials } from '@/api/client'
import { registerPatient, type PatientRegistration } from '@/api/patient'
import { registerStudent, type StudentRegistration } from '@/api/student'
import type { paths } from '@/api/schema'
import { isAppRole, type AppRole } from '@/api/roles'

/**
 * Who is signed in: one role and one token at a time. The token is kept in localStorage, unlike the
 * admin console (sessionStorage): phones close background tabs all the time, and the server gives app
 * users 30 days. Nothing else is stored. Server data belongs to TanStack Query, not here.
 */
type Me<P extends '/student/me' | '/patient/me'> =
  paths[P]['get']['responses'][200]['content']['application/json']
export type StudentProfile = Me<'/student/me'>
export type PatientProfile = Me<'/patient/me'>

export const SESSION_STORAGE_KEY = 'silah.app.session'

function readStorage(): Credentials | null {
  try {
    const parsed: unknown = JSON.parse(localStorage.getItem(SESSION_STORAGE_KEY) ?? 'null')
    if (parsed && typeof parsed === 'object') {
      const { role, token } = parsed as Record<string, unknown>
      if (isAppRole(role) && typeof token === 'string' && token) return { role, token }
    }
  } catch {
    // corrupted or unavailable storage: start signed out
  }
  return null
}

function writeStorage(value: Credentials | null) {
  try {
    if (value) localStorage.setItem(SESSION_STORAGE_KEY, JSON.stringify(value))
    else localStorage.removeItem(SESSION_STORAGE_KEY)
  } catch {
    // storage blocked: the session still works in memory for this page
  }
}

export const useSessionStore = defineStore('session', () => {
  const credentials = ref<Credentials | null>(readStorage())
  const student = ref<StudentProfile | null>(null)
  const patient = ref<PatientProfile | null>(null)
  /** Why the last profile load failed (shown by the shell with a retry). */
  const profileError = ref<unknown>(null)

  const role = computed<AppRole | null>(() => credentials.value?.role ?? null)
  const isAuthenticated = computed(() => credentials.value !== null)
  const profile = computed(() => student.value ?? patient.value)
  const profileLoaded = computed(() => profile.value !== null)

  function clear() {
    credentials.value = null
    student.value = null
    patient.value = null
    profileError.value = null
    writeStorage(null)
  }

  function start(next: Credentials) {
    clear()
    credentials.value = next
    writeStorage(next)
  }

  async function login(as: AppRole, email: string, password: string) {
    const body = { email, password }
    if (as === 'student') {
      const data = await unwrap(api.POST('/student/login', { body }))
      start({ role: as, token: data.token })
      student.value = data.student
    } else {
      const data = await unwrap(api.POST('/patient/login', { body }))
      start({ role: as, token: data.token })
      patient.value = data.patient
    }
  }

  /** Creates an account; the server signs it in at once. */
  async function register(body: StudentRegistration) {
    const data = await registerStudent(body)
    start({ role: 'student', token: data.token })
    student.value = data.student
  }
  async function registerAsPatient(body: PatientRegistration) {
    const data = await registerPatient(body)
    start({ role: 'patient', token: data.token })
    patient.value = data.patient
  }

  async function fetchProfile() {
    const token = credentials.value?.token
    // The session may change while the request is on its way: ignore an answer to the old one.
    const isCurrent = () => token !== undefined && credentials.value?.token === token
    try {
      if (role.value === 'student') {
        const data = await unwrap(api.GET('/student/me'))
        if (isCurrent()) student.value = data
      } else if (role.value === 'patient') {
        const data = await unwrap(api.GET('/patient/me'))
        if (isCurrent()) patient.value = data
      }
      if (isCurrent()) profileError.value = null
    } catch (e) {
      if (isCurrent()) profileError.value = e
      throw e
    }
  }

  /** Revokes the token on the server (best effort) and forgets the session on this device. */
  async function logout() {
    try {
      if (role.value === 'student') await unwrap(api.POST('/student/logout'))
      else if (role.value === 'patient') await unwrap(api.POST('/patient/logout'))
    } catch {
      // already expired or offline: the local session is cleared anyway
    }
    clear()
  }

  /** True when another tab signed in or out, so this tab shows a session that no longer exists. */
  function changedElsewhere(): boolean {
    return readStorage()?.token !== credentials.value?.token
  }

  return {
    credentials,
    role,
    isAuthenticated,
    student,
    patient,
    profile,
    profileLoaded,
    profileError,
    clear,
    login,
    register,
    registerAsPatient,
    fetchProfile,
    logout,
    changedElsewhere,
  }
})
