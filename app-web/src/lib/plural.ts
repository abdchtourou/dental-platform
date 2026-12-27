import { t } from '@/i18n'
import type ar from '@/i18n/ar'
import { arabicPlural, formatNumber } from './format'

/** A counted noun («مهمتان», «٥ مهام») from the group `counts.<key>` of the texts. */
export function counted(key: keyof (typeof ar)['counts'], n: number) {
  return t(`counts.${key}.${arabicPlural(n)}`, { n: formatNumber(n) })
}
