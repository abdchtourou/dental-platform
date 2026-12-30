import { toLatinDigits } from './digits'

/** What the QR under the scratch layer holds: `v1:<serial>:<activation code>`. Null for any other QR. */
export function parseCardQr(text: string): { serial: string; code: string } | null {
  const match = /^v1:([^:]+):([^:]+)$/.exec(text.trim())
  return match ? { serial: match[1]!, code: match[2]! } : null
}

/** The visible number of a card (DMS-002400), not its secret code, which has 12 characters. */
export function isSerial(cleaned: string): boolean {
  return /^[A-Z]{2,4}-?\d{1,7}$/.test(cleaned)
}

/** A code as typed: Latin digits, capital letters, no spaces. */
export function cleanCode(typed: string): string {
  return toLatinDigits(typed).replace(/\s+/g, '').toUpperCase()
}
