import { newUuid } from '@/api/idempotency'

const KEY = 'silah.app.device'
let current: string | null = null

/** One random id per browser. Card activation sends it, so that guessing codes can be limited. */
export function deviceId(): string {
  if (current) return current
  try {
    current = localStorage.getItem(KEY)
    if (!current) localStorage.setItem(KEY, (current = newUuid()))
  } catch {
    current ??= newUuid() // storage blocked: the same id until the page is closed
  }
  return current
}
