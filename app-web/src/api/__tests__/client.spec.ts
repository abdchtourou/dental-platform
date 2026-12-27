import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api, configureAuth, unwrap, type Credentials } from '../client'
import { newUuid } from '../idempotency'
import { roleOfPath } from '../roles'

const reply = (status: number, body: unknown = {}) =>
  new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })

describe('role isolation in the API client', () => {
  let current: Credentials | null
  const expired = vi.fn<() => void>()
  const fetchMock = vi.fn<(request: Request) => Promise<Response>>()

  beforeEach(() => {
    current = { role: 'student', token: 'student-token' }
    expired.mockReset()
    fetchMock.mockReset()
    configureAuth({ getCredentials: () => current, onUnauthorized: expired })
  })
  afterEach(() => vi.restoreAllMocks())

  const sentToken = () => fetchMock.mock.calls[0]![0].headers.get('Authorization')

  it('maps every path to the role that owns it', () => {
    expect(roleOfPath('/student/me')).toBe('student')
    expect(roleOfPath('/app/v1/bookings')).toBe('student')
    expect(roleOfPath('/patient/me')).toBe('patient')
    expect(roleOfPath('/app/v1/patient/bookings')).toBe('patient')
    expect(roleOfPath('/admin/me')).toBeNull()
  })

  it('sends the token to its own role', async () => {
    fetchMock.mockResolvedValue(reply(200))
    await api.GET('/student/me', { fetch: fetchMock })
    expect(sentToken()).toBe('Bearer student-token')
  })

  it('never sends a student token to patient or admin routes', async () => {
    fetchMock.mockImplementation(async () => reply(200))
    await api.GET('/app/v1/patient/profile', { fetch: fetchMock })
    expect(sentToken()).toBeNull()
    fetchMock.mockClear()
    await api.GET('/admin/me', { fetch: fetchMock })
    expect(sentToken()).toBeNull()
  })

  it('ends the session when the current token is refused', async () => {
    fetchMock.mockResolvedValue(reply(401, { code: 'unauthenticated' }))
    await expect(unwrap(api.GET('/student/me', { fetch: fetchMock }))).rejects.toMatchObject({
      status: 401,
    })
    expect(expired).toHaveBeenCalledOnce()
  })

  it('keeps the session on a wrong password and on a late answer to an old token', async () => {
    current = null
    fetchMock.mockResolvedValueOnce(reply(401, { code: 'invalid_credentials' }))
    await api.POST('/student/login', {
      body: { email: 'a@b.c', password: 'x' },
      fetch: fetchMock,
    })
    current = { role: 'student', token: 'old' }
    fetchMock.mockImplementationOnce(async () => {
      current = { role: 'student', token: 'new' }
      return reply(401)
    })
    await api.GET('/student/me', { fetch: fetchMock })
    expect(expired).not.toHaveBeenCalled()
  })
})

describe('newUuid', () => {
  it('makes a valid v4 id without crypto.randomUUID (plain HTTP on a phone)', () => {
    const real = globalThis.crypto
    vi.stubGlobal('crypto', { getRandomValues: real.getRandomValues.bind(real) })
    const id = newUuid()
    vi.unstubAllGlobals()
    expect(id).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/)
  })
})
