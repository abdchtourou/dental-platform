import { t } from '@/i18n'

/** How a course was opened: «مجانية», «ببطاقة» or «من الإدارة». */
export function courseSource(source: string): string {
  if (source === 'free') return t('myCourses.free')
  return t(source === 'manual' ? 'myCourses.byAdmin' : 'myCourses.byCard')
}
