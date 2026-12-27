import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { api, unwrap, type Schemas } from '@/api/client'

/**
 * Who is signed in. The bearer token lives in memory and in sessionStorage (survives a reload of this
 * tab, gone when the tab closes; never localStorage). Server data does not live here: it goes through
 * TanStack Query. Only the session (token, admin, role, permissions) does.
 */

export type Role = Schemas['Admin']['role']

export type Permission =
  | 'read'
  | 'catalog.manage'
  | 'academic_years.manage'
  | 'terms.manage'
  | 'batches.create'
  | 'batches.approve'
  | 'batches.deliver'
  | 'offices.collect'
  | 'offices.adjust'
  | 'verifications.review'
  | 'students.manual_credit'
  | 'students.change_university'
  | 'students.card_visibility'
  | 'reports.handle'
  | 'contacts.handle'
  | 'fraud.review'
  | 'cards.lookup'
  | 'task_images.remove'
  | 'admins.manage'

/** The signed-in panel user, as GET /admin/me, login and login/mfa return it. */
export type AdminProfile = Schemas['Admin']

/** `full`: normal session. `mfa_setup`: restricted token that only works on mfa/setup, mfa/confirm, logout. */
export type TokenKind = 'full' | 'mfa_setup'

export type LoginOutcome =
  { kind: 'session' } | { kind: 'mfa'; challenge: string; expiresIn: number } | { kind: 'setup' }

const STORAGE_KEY = 'silah.admin.session'

interface StoredSession {
  token: string
  kind: TokenKind
}

function readStorage(): StoredSession | null {
  try {
    const raw = sessionStorage.getItem(STORAGE_KEY)
    if (!raw) return null
    const parsed: unknown = JSON.parse(raw)
    if (
      parsed &&
      typeof parsed === 'object' &&
      typeof (parsed as StoredSession).token === 'string' &&
      ((parsed as StoredSession).kind === 'full' || (parsed as StoredSession).kind === 'mfa_setup')
    ) {
      return parsed as StoredSession
    }
  } catch {
    // corrupted or unavailable storage: start signed out
  }
  return null
}

function writeStorage(value: StoredSession | null) {
  try {
    if (value) sessionStorage.setItem(STORAGE_KEY, JSON.stringify(value))
    else sessionStorage.removeItem(STORAGE_KEY)
  } catch {
    // storage blocked: the session still works in memory for this page
  }
}

export const useSessionStore = defineStore('session', () => {
  const stored = readStorage()
  const token = ref<string | null>(stored?.token ?? null)
  const tokenKind = ref<TokenKind | null>(stored?.kind ?? null)
  const admin = ref<AdminProfile | null>(null)
  const role = ref<Role | null>(null)
  const permissions = ref<string[]>([])
  /** True once GET /admin/me answered for the current token. */
  const profileLoaded = ref(false)
  /** Why the last GET /admin/me failed (shown by the shell with a retry). */
  const profileError = ref<unknown>(null)

  const isAuthenticated = computed(() => token.value !== null && tokenKind.value === 'full')
  const needsMfaSetup = computed(() => token.value !== null && tokenKind.value === 'mfa_setup')

  function can(permission: Permission): boolean {
    return permissions.value.includes(permission)
  }

  function setToken(value: string, kind: TokenKind) {
    token.value = value
    tokenKind.value = kind
    profileLoaded.value = false
    writeStorage({ token: value, kind })
  }

  function clear() {
    token.value = null
    tokenKind.value = null
    admin.value = null
    role.value = null
    permissions.value = []
    profileLoaded.value = false
    writeStorage(null)
  }

  function applySession(data: Schemas['AdminSession']) {
    setToken(data.token, 'full')
    admin.value = data.admin
    role.value = data.admin.role
    permissions.value = data.permissions
  }

  async function login(email: string, password: string): Promise<LoginOutcome> {
    const data = await unwrap(api.POST('/admin/login', { body: { email, password } }))
    if ('mfa_required' in data) {
      return { kind: 'mfa', challenge: data.challenge, expiresIn: data.expires_in }
    }
    if ('mfa_setup_required' in data) {
      clear()
      setToken(data.token, 'mfa_setup')
      admin.value = data.admin
      role.value = data.admin.role
      return { kind: 'setup' }
    }
    applySession(data)
    return { kind: 'session' }
  }

  async function completeMfa(challenge: string, input: { code?: string; recoveryCode?: string }) {
    const data = await unwrap(
      api.POST('/admin/login/mfa', {
        body: {
          challenge,
          code: input.code ?? null,
          recovery_code: input.recoveryCode ?? null,
        },
      }),
    )
    applySession(data)
  }

  async function startMfaSetup() {
    return unwrap(api.POST('/admin/mfa/setup'))
  }

  /** Confirms enrolment; the restricted token is replaced by a full one. Returns the recovery codes. */
  async function confirmMfa(code: string): Promise<string[]> {
    const data = await unwrap(api.POST('/admin/mfa/confirm', { body: { code } }))
    setToken(data.token, 'full')
    await fetchProfile()
    return data.recovery_codes
  }

  async function fetchProfile() {
    let data: Schemas['MeResponse']
    try {
      data = await unwrap(api.GET('/admin/me'))
    } catch (e) {
      profileError.value = e
      throw e
    }
    profileError.value = null
    admin.value = data.admin
    role.value = data.role
    permissions.value = data.permissions
    profileLoaded.value = true
  }

  /** The server answered 403 `mfa_required`: this token may only be used to enrol in MFA. */
  function markMfaSetupRequired() {
    if (!token.value) return
    tokenKind.value = 'mfa_setup'
    permissions.value = []
    profileLoaded.value = false
    writeStorage({ token: token.value, kind: 'mfa_setup' })
  }

  /** Revokes the token on the server (best effort) and forgets the session locally. */
  async function logout() {
    if (token.value) {
      try {
        await unwrap(api.POST('/admin/logout'))
      } catch {
        // already expired or offline: the local session is cleared anyway
      }
    }
    clear()
  }

  return {
    token,
    tokenKind,
    admin,
    role,
    permissions,
    profileLoaded,
    profileError,
    isAuthenticated,
    needsMfaSetup,
    can,
    clear,
    login,
    completeMfa,
    startMfaSetup,
    confirmMfa,
    fetchProfile,
    markMfaSetupRequired,
    logout,
  }
})
