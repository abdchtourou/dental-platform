import type { StudentRegistration } from '@/api/student'

export type HeardFrom = NonNullable<StudentRegistration['heard_from']>

/** The answers the server accepts, in the order of the list. */
export const HEARD_FROM: readonly HeardFrom[] = [
  'class_group',
  'friend',
  'social_media',
  'university',
  'other',
]
