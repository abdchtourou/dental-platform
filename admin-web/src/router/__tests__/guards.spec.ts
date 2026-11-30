import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

const meFor = (permissions: string[], role = 'support') => ({
  admin: { id: 3, full_name: 'X', email: 'x@y.z', role, is_active: true, mfa_enabled: false },
  role,
  permissions,
  mfa_required: false,
})

async function setup(
  stored: { token: string; kind: 'full' | 'mfa_setup' } | null,
  me: unknown,
  status = 200,
) {
  sessionStorage.clear()
  if (stored) sessionStorage.setItem('silah.admin.session', JSON.stringify(stored))
  vi.stubGlobal(
    'fetch',
    vi.fn<typeof fetch>(
      async () =>
        new Response(JSON.stringify(me), {
          status,
          headers: { 'Content-Type': 'application/json' },
        }),
    ),
  )
  vi.resetModules()
  setActivePinia(createPinia())
  const { router } = await import('../index')
  return router
}

beforeEach(() => vi.unstubAllGlobals())

describe('route guards', () => {
  it('sends anonymous users to login and remembers where they were going', async () => {
    const router = await setup(null, {})
    await router.push('/batches')
    expect(router.currentRoute.value.name).toBe('login')
    expect(router.currentRoute.value.query.redirect).toBe('/batches')
  })

  it('lets a signed-in user through when the role has the permission', async () => {
    const router = await setup({ token: 'T', kind: 'full' }, meFor(['read', 'cards.lookup']))
    await router.push('/cards/lookup')
    expect(router.currentRoute.value.name).toBe('card-lookup')
  })

  it('shows the forbidden page when the role lacks the permission', async () => {
    const router = await setup({ token: 'T', kind: 'full' }, meFor(['read']))
    await router.push('/admins')
    expect(router.currentRoute.value.name).toBe('forbidden')
  })

  it('keeps support out of the verification queue (verifications.review)', async () => {
    const router = await setup({ token: 'T', kind: 'full' }, meFor(['read', 'cards.lookup']))
    await router.push('/verifications/5')
    expect(router.currentRoute.value.name).toBe('forbidden')
    await router.push('/activation-log')
    expect(router.currentRoute.value.name).toBe('activation-log')
  })

  it('keeps a restricted (MFA setup) token on the setup page', async () => {
    const router = await setup({ token: 'R', kind: 'mfa_setup' }, {})
    await router.push('/home')
    expect(router.currentRoute.value.name).toBe('mfa-setup')
  })

  it('redirects a signed-in user away from login', async () => {
    const router = await setup({ token: 'T', kind: 'full' }, meFor(['read']))
    await router.push('/login')
    expect(router.currentRoute.value.name).toBe('home')
  })

  it('goes back to login with reason=expired when the token was revoked', async () => {
    const router = await setup(
      { token: 'T', kind: 'full' },
      { code: 'unauthenticated', message: 'x' },
      401,
    )
    await router.push('/batches')
    expect(router.currentRoute.value.name).toBe('login')
    expect(router.currentRoute.value.query.reason).toBe('expired')
  })
})
