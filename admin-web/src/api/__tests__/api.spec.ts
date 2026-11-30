import { describe, expect, it } from 'vitest'
import { ApiError, networkError, toApiError } from '../errors'
import { createIdempotencyKey } from '../idempotency'
import { errorMessage, fieldErrors, formatWait } from '@/lib/errorMessage'

describe('toApiError', () => {
  it('maps the backend error shape', () => {
    const e = toApiError(422, {
      code: 'validation_failed',
      message: 'حقل السبب مطلوب.',
      field: 'reason',
      errors: { reason: ['حقل السبب مطلوب.'] },
    })
    expect(e).toBeInstanceOf(ApiError)
    expect(e.isValidation).toBe(true)
    expect(e.field).toBe('reason')
    expect(e.fieldErrors.reason).toEqual(['حقل السبب مطلوب.'])
  })

  it('reads retry_after from the body or the Retry-After header', () => {
    expect(
      toApiError(429, { code: 'too_many_requests', message: '', retry_after: 42 }).retryAfter,
    ).toBe(42)
    const headers = new Headers({ 'Retry-After': '17' })
    expect(toApiError(429, { code: 'too_many_requests', message: '' }, headers).retryAfter).toBe(17)
  })

  it('keeps extra fields such as attempts_left', () => {
    const e = toApiError(401, { code: 'mfa_code_invalid', message: 'x', attempts_left: 3 })
    expect(e.details.attempts_left).toBe(3)
  })

  it('handles non-JSON bodies', () => {
    expect(toApiError(502, 'Bad gateway').code).toBe('server_error')
    expect(toApiError(404, null).code).toBe('http_404')
  })
})

describe('errorMessage', () => {
  it('words a few codes itself (what the screen did next)', () => {
    expect(
      errorMessage(toApiError(409, { code: 'report_closed', message: 'هذا البلاغ مغلق بالفعل.' })),
    ).toContain('حدّثنا التفاصيل')
  })

  it('shows the server message when it is already Arabic', () => {
    expect(
      errorMessage(toApiError(409, { code: 'something_new', message: 'البادئة مقفلة.' })),
    ).toBe('البادئة مقفلة.')
  })

  it('falls back by status for unknown English messages', () => {
    expect(errorMessage(toApiError(409, { code: 'x', message: 'Conflict' }))).toContain(
      'تغيّرت البيانات',
    )
    expect(errorMessage(toApiError(403, { code: 'y', message: 'No' }))).toBe(
      'ليست لديك صلاحية لهذا الإجراء.',
    )
    expect(errorMessage(toApiError(500, {}))).toContain('الخادم')
    expect(errorMessage(networkError())).toContain('تعذّر الاتصال')
    expect(errorMessage(new Error('boom'))).toContain('خطأ غير متوقع')
  })

  it('includes the wait time on rate limits', () => {
    const text = errorMessage(
      toApiError(429, { code: 'too_many_attempts', message: 'x', retry_after: 42 }),
    )
    expect(text).toContain('٤٢')
    expect(formatWait(150)).toContain('٣')
  })

  it('maps validation errors to fields', () => {
    const e = toApiError(422, {
      code: 'validation_failed',
      message: 'م',
      field: 'email',
      errors: { email: ['م'] },
    })
    expect(fieldErrors(e)).toEqual({ email: 'م' })
    expect(fieldErrors(toApiError(500, {}))).toEqual({})
  })
})

describe('idempotency key', () => {
  it('reuses one key per submission until reset', () => {
    const key = createIdempotencyKey()
    const first = key.current()
    expect(key.current()).toBe(first)
    key.reset()
    expect(key.current()).not.toBe(first)
  })
})
