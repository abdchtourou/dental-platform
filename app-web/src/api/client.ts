import createClient, { type Middleware } from 'openapi-fetch'
import type { components, paths } from './schema'
import { networkError, toApiError } from './errors'
import { roleOfPath, type AppRole } from './roles'

/**
 * Typed API client generated from ../backend/docs/openapi.json (`npm run api:types`).
 * The session is injected by main.ts, so this module has no dependency on Pinia and never logs or
 * stores anything itself.
 */
export type Schemas = components['schemas']

export const API_BASE_URL = import.meta.env.VITE_API_BASE_URL || '/api'

export interface Credentials {
  role: AppRole
  token: string
}

let getCredentials: () => Credentials | null = () => null
let onUnauthorized: () => void = () => {}

/** onUnauthorized: the current token was refused (expired after 30 days, or revoked). */
export function configureAuth(options: {
  getCredentials: () => Credentials | null
  onUnauthorized: () => void
}) {
  getCredentials = options.getCredentials
  onUnauthorized = options.onUnauthorized
}

const authMiddleware: Middleware = {
  onRequest({ request, schemaPath }) {
    request.headers.set('Accept', 'application/json')
    const current = getCredentials()
    // A student token is never sent to a patient route, and the other way round.
    if (current && roleOfPath(schemaPath) === current.role) {
      request.headers.set('Authorization', `Bearer ${current.token}`)
    }
    return request
  },
  onResponse({ request, response }) {
    if (response.status !== 401) return response
    // Only the token in use can end the session: a wrong password carries no token, and a late answer
    // to an earlier session carries an old one.
    const sent = request.headers.get('Authorization')
    const current = getCredentials()
    if (sent && current && sent === `Bearer ${current.token}`) onUnauthorized()
    return response
  },
}

export const api = createClient<paths>({ baseUrl: API_BASE_URL })
api.use(authMiddleware)

type FetchResult<T> = { data?: T; error?: unknown; response: Response }

/**
 * Awaits an openapi-fetch call and returns its data, or throws an ApiError (network failures
 * included). Use it in every query and mutation:
 *   const me = await unwrap(api.GET('/student/me'))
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
