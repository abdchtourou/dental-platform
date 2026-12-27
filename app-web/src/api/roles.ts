/** The two kinds of people who use this app. One session has exactly one role. */
export const ROLES = ['student', 'patient'] as const
export type AppRole = (typeof ROLES)[number]

export function isAppRole(value: unknown): value is AppRole {
  return value === 'student' || value === 'patient'
}

/**
 * Which role an API path belongs to. The student API is everything under /app/v1 except
 * /app/v1/patient. Any other path (such as /admin) belongs to nobody here and never gets a token.
 */
export function roleOfPath(path: string): AppRole | null {
  if (path.startsWith('/patient/') || path.startsWith('/app/v1/patient/')) return 'patient'
  if (path.startsWith('/student/') || path.startsWith('/app/v1/')) return 'student'
  return null
}
