/**
 * Idempotency keys for POST /admin/batches and POST /admin/offices/{id}/payments.
 *
 * One key per form submission: `current()` returns the same key for retries and double clicks until
 * `reset()` is called after a success (or when the form content changes), so the server can return
 * the first answer instead of creating a second batch or payment.
 */
export function createIdempotencyKey() {
  let key: string | null = null
  return {
    current(): string {
      key ??= crypto.randomUUID()
      return key
    },
    reset(): void {
      key = null
    },
  }
}

export const IDEMPOTENCY_HEADER = 'Idempotency-Key'
