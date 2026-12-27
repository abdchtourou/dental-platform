import { t } from '@/i18n'
import { formatNumber } from './format'

/** How many patients wait, as the API allows a student to see it: null means some, but fewer than five. */
export function waitingLabel(count: number | null, form: 'course' | 'task'): string {
  if (count === 0) return t('waiting.none')
  return t(`waiting.${form}`, { n: count === null ? t('waiting.few') : formatNumber(count) })
}
