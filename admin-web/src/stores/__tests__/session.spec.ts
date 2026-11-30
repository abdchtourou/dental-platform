import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

type Handler = (req: Request) => { status: number; body: unknown }

/** Replaces fetch with a tiny router over "METHOD /path" keys. */
function mockFetch(routes: Record<string, Handler>) {
  const calls: Request[] = []
  const fn = vi.fn<typeof fetch>(async (input: RequestInfo | URL, init?: RequestInit) => {
    const req = input instanceof Request ? input : new Request(input, init)
    calls.push(req)
    const path = new URL(req.url).pathname.replace(/^\/api/, '')
    const handler = routes[`${req.method} ${path}`]
    const { status, body } = handler
      ? handler(req)
      : { status: 404, body: { code: 'not_found', message: '' } }
    return new Response(JSON.stringify(body), {
      status,
      headers: { 'Content-Type': 'application/json' },
    })
  })
  vi.stubGlobal('fetch', fn)
  return calls
}

const ME = {
  admin: {
    id: 2,
    full_name: 'Auditor',
    email: 'auditor@dental.com',
    role: 'auditor',
    is_active: true,
    mfa_enabled: false,
  },
  role: 'auditor',
  permissions: ['read', 'fraud.review'],
  mfa_required: false,
}

async function loadStore() {
  vi.resetModules()
  const { useSessionStore } = await import('../session')
  const client = await import('@/api/client')
  setActivePinia(createPinia())
  const store = useSessionStore()
  client.configureAuth({
    getToken: () => store.token,
    onUnauthorized: vi.fn<(path: string) => void>(),
    onMfaRequired: vi.fn<(path: string) => void>(),
  })
  return { store, client }
}

beforeEach(() => {
  sessionStorage.clear()
  localStorage.clear()
})
afterEach(() => {
  vi.unstubAllGlobals()
})

describe('session store', () => {
  it('stores the token in sessionStorage only, never localStorage', async () => {
    mockFetch({
      'POST /admin/login': () => ({
        status: 200,
        body: { admin: ME.admin, permissions: ME.permissions, token: 'T1' },
      }),
    })
    const { store } = await loadStore()
    const outcome = await store.login('auditor@dental.com', 'pw')
    expect(outcome).toEqual({ kind: 'session' })
    expect(store.isAuthenticated).toBe(true)
    expect(store.can('fraud.review')).toBe(true)
    expect(store.can('admins.manage')).toBe(false)
    expect(sessionStorage.getItem('silah.admin.session')).toContain('T1')
    expect(localStorage.length).toBe(0)
  })

  it('returns the MFA challenge without a token', async () => {
    mockFetch({
      'POST /admin/login': () => ({
        status: 200,
        body: { mfa_required: true, challenge: 'C', expires_in: 300 },
      }),
    })
    const { store } = await loadStore()
    expect(await store.login('a@b.c', 'pw')).toEqual({
      kind: 'mfa',
      challenge: 'C',
      expiresIn: 300,
    })
    expect(store.token).toBeNull()
  })

  it('completes the MFA step with a code', async () => {
    const calls = mockFetch({
      'POST /admin/login/mfa': () => ({
        status: 200,
        body: { admin: ME.admin, permissions: ME.permissions, token: 'T2' },
      }),
    })
    const { store } = await loadStore()
    await store.completeMfa('C', { code: '123456' })
    expect(await calls[0]!.clone().json()).toEqual({
      challenge: 'C',
      code: '123456',
      recovery_code: null,
    })
    expect(store.isAuthenticated).toBe(true)
  })

  it('keeps a restricted token for MFA enrolment', async () => {
    mockFetch({
      'POST /admin/login': () => ({
        status: 200,
        body: {
          mfa_setup_required: true,
          admin: { id: 1, role: 'super_admin' },
          permissions: [],
          token: 'R',
        },
      }),
      'POST /admin/mfa/confirm': () => ({
        status: 200,
        body: { mfa_enabled: true, recovery_codes: ['a', 'b'], token: 'FULL' },
      }),
      'GET /admin/me': () => ({ status: 200, body: { ...ME, role: 'super_admin' } }),
    })
    const { store } = await loadStore()
    expect(await store.login('a@b.c', 'pw')).toEqual({ kind: 'setup' })
    expect(store.needsMfaSetup).toBe(true)
    expect(store.isAuthenticated).toBe(false)
    expect(await store.confirmMfa('123456')).toEqual(['a', 'b'])
    expect(store.token).toBe('FULL')
    expect(store.isAuthenticated).toBe(true)
  })

  it('sends the bearer token and Accept header', async () => {
    const calls = mockFetch({ 'GET /admin/me': () => ({ status: 200, body: ME }) })
    sessionStorage.setItem('silah.admin.session', JSON.stringify({ token: 'T9', kind: 'full' }))
    const { store } = await loadStore()
    await store.fetchProfile()
    expect(calls[0]!.headers.get('Authorization')).toBe('Bearer T9')
    expect(calls[0]!.headers.get('Accept')).toBe('application/json')
    expect(store.role).toBe('auditor')
    expect(store.profileLoaded).toBe(true)
  })

  it('logs out on the server and forgets everything locally', async () => {
    const calls = mockFetch({
      'POST /admin/logout': () => ({ status: 200, body: { logged_out: true, revoked_tokens: 1 } }),
    })
    sessionStorage.setItem('silah.admin.session', JSON.stringify({ token: 'T9', kind: 'full' }))
    const { store } = await loadStore()
    await store.logout()
    expect(calls).toHaveLength(1)
    expect(store.token).toBeNull()
    expect(sessionStorage.getItem('silah.admin.session')).toBeNull()
  })

  it('still clears the session when logout fails (offline)', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(async () => Promise.reject(new TypeError('offline'))),
    )
    sessionStorage.setItem('silah.admin.session', JSON.stringify({ token: 'T9', kind: 'full' }))
    const { store } = await loadStore()
    await store.logout()
    expect(store.token).toBeNull()
  })

  it('ignores corrupted storage', async () => {
    sessionStorage.setItem('silah.admin.session', '{not json')
    const { store } = await loadStore()
    expect(store.token).toBeNull()
  })
})

describe('API client hooks', () => {
  it('calls onUnauthorized on a 401 outside login, not on login', async () => {
    mockFetch({
      'GET /admin/me': () => ({
        status: 401,
        body: { code: 'unauthenticated', message: 'Unauthenticated.' },
      }),
      'POST /admin/login': () => ({
        status: 401,
        body: { code: 'invalid_credentials', message: 'Invalid credentials' },
      }),
    })
    vi.resetModules()
    const client = await import('@/api/client')
    const onUnauthorized = vi.fn<(path: string) => void>()
    client.configureAuth({
      getToken: () => 'T',
      onUnauthorized,
      onMfaRequired: vi.fn<(path: string) => void>(),
    })
    await expect(
      client.unwrap(client.api.POST('/admin/login', { body: { email: 'a', password: 'b' } })),
    ).rejects.toMatchObject({
      code: 'invalid_credentials',
    })
    expect(onUnauthorized).not.toHaveBeenCalled()
    await expect(client.unwrap(client.api.GET('/admin/me'))).rejects.toMatchObject({ status: 401 })
    expect(onUnauthorized).toHaveBeenCalledTimes(1)
  })

  it('calls onMfaRequired on 403 mfa_required', async () => {
    mockFetch({
      'GET /admin/nav-badges': () => ({
        status: 403,
        body: { code: 'mfa_required', message: 'Set up MFA' },
      }),
    })
    vi.resetModules()
    const client = await import('@/api/client')
    const onMfaRequired = vi.fn<(path: string) => void>()
    client.configureAuth({
      getToken: () => 'T',
      onUnauthorized: vi.fn<(path: string) => void>(),
      onMfaRequired,
    })
    await expect(client.unwrap(client.api.GET('/admin/nav-badges'))).rejects.toMatchObject({
      status: 403,
    })
    expect(onMfaRequired).toHaveBeenCalledTimes(1)
  })

  it('turns a network failure into status 0', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(async () => Promise.reject(new TypeError('offline'))),
    )
    vi.resetModules()
    const client = await import('@/api/client')
    await expect(client.unwrap(client.api.GET('/admin/me'))).rejects.toMatchObject({
      status: 0,
      code: 'network_error',
    })
  })
})
