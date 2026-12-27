import { t, te } from '@/i18n'

/** The Arabic text of the reason an admin chose, or '' when there is none that we know. */
export function rejectionReason(code: string | null | undefined): string {
  const key = `verification.reasons.${code}`
  return code && te(key) ? t(key) : ''
}
