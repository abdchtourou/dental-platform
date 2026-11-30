import createClient, { type Middleware } from 'openapi-fetch'
import type { components, paths } from './schema'
import { networkError, toApiError } from './errors'

/**
 * Typed API client generated from docs/openapi.json (`npm run api:types`).
 * The token and the "session expired" handler are injected by the session store, so this module
 * has no dependency on Pinia and never logs or stores anything itself.
 */
/** Every response shape of the API, generated from docs/openapi.json. */
export type Schemas = components['schemas']

export const API_BASE_URL = import.meta.env.VITE_API_BASE_URL || '/api'

type TokenGetter = () => string | null
type Handler = (path: string) => void

let getToken: TokenGetter = () => null
let onUnauthorized: Handler = () => {}
let onMfaRequired: Handler = () => {}

/**
 * - onUnauthorized: any 401 outside the login calls (token expired or revoked).
 * - onMfaRequired: 403 `mfa_required` (restricted token, or MFA became mandatory for this role).
 */
export function configureAuth(options: {
  getToken: TokenGetter
  onUnauthorized: Handler
  onMfaRequired: Handler
}) {
  getToken = options.getToken
  onUnauthorized = options.onUnauthorized
  onMfaRequired = options.onMfaRequired
}

/** Paths where a 401 is an answer to the user's input (wrong password / code), not an expired session. */
const AUTH_PATHS = ['/admin/login', '/admin/login/mfa']
/** The restricted token is meant for these; a 403 there is a real answer, not a redirect trigger. */
const MFA_SETUP_PATHS = ['/admin/mfa/setup', '/admin/mfa/confirm', '/admin/logout']

const authMiddleware: Middleware = {
  onRequest({ request }) {
    request.headers.set('Accept', 'application/json')
    const token = getToken()
    if (token && !request.headers.has('Authorization')) {
      request.headers.set('Authorization', `Bearer ${token}`)
    }
    return request
  },
  async onResponse({ response, schemaPath }) {
    if (response.status === 401 && !AUTH_PATHS.includes(schemaPath)) {
      onUnauthorized(schemaPath)
    } else if (response.status === 403 && !MFA_SETUP_PATHS.includes(schemaPath)) {
      const body: unknown = await response
        .clone()
        .json()
        .catch(() => null)
      if (
        body &&
        typeof body === 'object' &&
        (body as { code?: unknown }).code === 'mfa_required'
      ) {
        onMfaRequired(schemaPath)
      }
    }
    return response
  },
}

export const api = createClient<paths>({ baseUrl: API_BASE_URL })
api.use(authMiddleware)

type FetchResult<T> = { data?: T; error?: unknown; response: Response }

/**
 * Awaits an openapi-fetch call and returns its data, or throws an ApiError
 * (network failures included). Use it in every query and mutation:
 *   const me = await unwrap(api.GET('/admin/me'))
 */
export async function unwrap<T>(call: Promise<FetchResult<T>>): Promise<T> {
  let result: FetchResult<T>
  try {
    result = await call
  } catch (e) {
    throw networkError(e)
  }
  const { data, error, response } = result
  if (!response.ok) throw toApiError(response.status, error, response.headers)
  return data as T
}
