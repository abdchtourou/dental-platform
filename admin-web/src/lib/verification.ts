/** Small pure helpers for the verification and activation-log screens (unit-tested). */

/** Whole seconds from `now` until `iso` (0 when past or invalid). */
export function secondsUntil(iso: string, now: number = Date.now()): number {
  const at = new Date(iso).getTime()
  if (Number.isNaN(at)) return 0
  return Math.max(0, Math.ceil((at - now) / 1000))
}

/** First letter of the name for the queue avatar (frame 41: «ر» for «ريم قاسم»). */
export function initial(name: string): string {
  const first = name.trim().charAt(0)
  return first || '؟'
}

/**
 * Where to go after a 409 (another reviewer decided first): the first pending request in the refreshed
 * queue that isn't the one just lost, or null for the empty state.
 */
export function nextPendingAfterConflict(queueIds: number[], lostId: number): number | null {
  return queueIds.find((id) => id !== lostId) ?? null
}

/**
 * Device id for the table: short ids in full, long ones (installation UUIDs) as «…» + their last
 * characters, which tell devices apart (frame 55 shows «Android · 5f10»). The full id is in the title,
 * the accessible name and the device filter.
 */
export function shortDevice(deviceId: string, max = 16, tail = 8): string {
  return deviceId.length > max ? `…${deviceId.slice(-tail)}` : deviceId
}

const PLATFORM_LABELS = { android: 'Android', ios: 'iOS' } as const

/**
 * «Android · …e7c2d4f1» as in frame 55. The platform is sent by the app since the backend fix (#17);
 * older rows have none and show the device id alone.
 */
export function deviceLabel(
  platform: keyof typeof PLATFORM_LABELS | null | undefined,
  deviceId: string | null | undefined,
): string {
  if (!deviceId) return platform ? PLATFORM_LABELS[platform] : '—'
  return platform
    ? `${PLATFORM_LABELS[platform]} · ${shortDevice(deviceId)}`
    : shortDevice(deviceId)
}

/** Validates the YYYY-MM-DD range of the activation log filter. */
export function isDateRangeValid(from: string, to: string): boolean {
  if (!from || !to) return true
  return from <= to
}
