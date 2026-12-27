import { isApiError, type ApiError } from '@/api/errors'
import { t, te } from '@/i18n'
import { LOCALE } from './format'

const ARABIC_LETTER = /[؀-ۿ]/

/** «٤٢ ثانية» / «٣ دقائق» for retry_after values. */
export function formatWait(seconds: number): string {
  const s = Math.max(1, Math.ceil(seconds))
  if (s < 60) {
    return new Intl.NumberFormat(LOCALE, {
      style: 'unit',
      unit: 'second',
      unitDisplay: 'long',
    }).format(s)
  }
  const m = Math.ceil(s / 60)
  return new Intl.NumberFormat(LOCALE, {
    style: 'unit',
    unit: 'minute',
    unitDisplay: 'long',
  }).format(m)
}

/**
 * The Arabic message to show for an error. Order: the few codes the panel words itself (a live wait
 * time, or what the screen did next), then the server's Arabic `message` (every API area answers in
 * Arabic), then a generic text by status (network failures, a proxy's HTML error page…).
 */
export function errorMessage(error: unknown): string {
  if (!isApiError(error)) return t('errors.generic')
  return apiErrorMessage(error)
}

function apiErrorMessage(e: ApiError): string {
  const wait = e.retryAfter !== undefined ? formatWait(e.retryAfter) : undefined
  const codeKey = `errors.codes.${e.code}`
  if (te(codeKey)) return t(codeKey, { time: wait ?? '' })
  if (e.message && ARABIC_LETTER.test(e.message)) return e.message
  if (e.isNetwork) return t('errors.network')
  if (e.isRateLimited)
    return wait ? t('errors.rateLimited', { time: wait }) : t('errors.rateLimitedNoTime')
  if (e.isForbidden) return t('errors.forbidden')
  if (e.status === 404) return t('errors.notFound')
  if (e.isConflict) return t('errors.conflict')
  if (e.isValidation) return t('errors.validation')
  if (e.status >= 500) return t('errors.server')
  return t('errors.generic')
}

/** Field → first Arabic message, for mapping 422 answers onto form fields. */
export function fieldErrors(error: unknown): Record<string, string> {
  if (!isApiError(error) || !error.isValidation) return {}
  const out: Record<string, string> = {}
  for (const [field, messages] of Object.entries(error.fieldErrors)) {
    if (messages[0]) out[field] = messages[0]
  }
  // Errors with a single `field` (e.g. `same_university`, `course_not_in_university`): the Arabic text
  // for a known code, otherwise the server message when it is Arabic, otherwise a generic Arabic text.
  if (error.field && !out[error.field]) out[error.field] = apiErrorMessage(error)
  return out
}
