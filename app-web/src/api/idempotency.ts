/**
 * Idempotency key for POST /app/v1/patient/bookings. One key per submission: `current()` returns the
 * same key for retries and double taps until `reset()` is called after a success.
 */
export function createIdempotencyKey() {
  let key: string | null = null
  return {
    current(): string {
      key ??= newUuid()
      return key
    },
    reset(): void {
      key = null
    },
  }
}

/** UUID v4. crypto.randomUUID needs HTTPS or localhost; a phone testing over the LAN IP has neither. */
export function newUuid(): string {
  if (typeof crypto.randomUUID === 'function') return crypto.randomUUID()
  const bytes = crypto.getRandomValues(new Uint8Array(16))
  bytes[6] = (bytes[6]! & 0x0f) | 0x40
  bytes[8] = (bytes[8]! & 0x3f) | 0x80
  const hex = [...bytes].map((b) => b.toString(16).padStart(2, '0')).join('')
  return [
    hex.slice(0, 8),
    hex.slice(8, 12),
    hex.slice(12, 16),
    hex.slice(16, 20),
    hex.slice(20),
  ].join('-')
}

export const IDEMPOTENCY_HEADER = 'Idempotency-Key'
