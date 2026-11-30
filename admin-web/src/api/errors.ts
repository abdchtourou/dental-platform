/**
 * One error type for every failed API call. The backend answers `{code, message, field?}`
 * (validation adds `errors`, rate limits add `retry_after`). Network failures get status 0.
 */
export class ApiError extends Error {
  readonly status: number
  readonly code: string
  readonly field?: string
  readonly fieldErrors: Record<string, string[]>
  readonly retryAfter?: number
  /** Extra fields some errors carry (e.g. `attempts_left` on a wrong MFA code). */
  readonly details: Record<string, unknown>

  constructor(init: {
    status: number
    code: string
    message: string
    field?: string
    fieldErrors?: Record<string, string[]>
    retryAfter?: number
    details?: Record<string, unknown>
  }) {
    super(init.message)
    this.name = 'ApiError'
    this.status = init.status
    this.code = init.code
    this.field = init.field
    this.fieldErrors = init.fieldErrors ?? {}
    this.retryAfter = init.retryAfter
    this.details = init.details ?? {}
  }

  get isNetwork(): boolean {
    return this.status === 0
  }
  get isUnauthenticated(): boolean {
    return this.status === 401
  }
  get isForbidden(): boolean {
    return this.status === 403
  }
  get isValidation(): boolean {
    return this.status === 422
  }
  get isConflict(): boolean {
    return this.status === 409
  }
  get isRateLimited(): boolean {
    return this.status === 429
  }
}

export function isApiError(e: unknown): e is ApiError {
  return e instanceof ApiError
}

function asRecord(value: unknown): Record<string, unknown> {
  return value && typeof value === 'object' && !Array.isArray(value)
    ? (value as Record<string, unknown>)
    : {}
}

/** Builds an ApiError from a failed response and its (possibly non-JSON) body. */
export function toApiError(status: number, body: unknown, headers?: Headers): ApiError {
  const b = asRecord(body)
  const code =
    typeof b.code === 'string' ? b.code : status >= 500 ? 'server_error' : `http_${status}`
  const message = typeof b.message === 'string' ? b.message : ''
  const field = typeof b.field === 'string' ? b.field : undefined
  const errorsRaw = asRecord(b.errors)
  const fieldErrors: Record<string, string[]> = {}
  for (const [k, v] of Object.entries(errorsRaw)) {
    if (Array.isArray(v)) fieldErrors[k] = v.filter((x): x is string => typeof x === 'string')
  }
  let retryAfter: number | undefined
  if (typeof b.retry_after === 'number') retryAfter = b.retry_after
  else if (headers?.get('Retry-After')) {
    const n = Number(headers.get('Retry-After'))
    if (Number.isFinite(n)) retryAfter = n
  }
  const { code: _c, message: _m, field: _f, errors: _e, retry_after: _r, ...details } = b
  return new ApiError({ status, code, message, field, fieldErrors, retryAfter, details })
}

export function networkError(cause?: unknown): ApiError {
  const err = new ApiError({ status: 0, code: 'network_error', message: '' })
  if (cause !== undefined) Object.defineProperty(err, 'cause', { value: cause })
  return err
}
