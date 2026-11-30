import { toLatinDigits } from './digits'

/** Serial format accepted by GET /admin/cards/{serial} (PRD 01-CRD): 2–4 letters, optional dash, 1–6 digits. */
export const SERIAL_PATTERN = /^[A-Za-z]{2,4}-?\d{1,6}$/

/** Cleans what a barcode scanner or a person typed: trims, removes inner spaces, Latin digits, upper case. */
export function cleanSerial(value: string): string {
  return toLatinDigits(value).replace(/\s+/g, '').toUpperCase()
}

export function isValidSerial(value: string): boolean {
  return SERIAL_PATTERN.test(cleanSerial(value))
}

/** Canonical form `PFX-000123` (the server accepts any form, this is for display and URLs). */
export function canonicalSerial(value: string): string | null {
  const clean = cleanSerial(value)
  const m = /^([A-Z]{2,4})-?(\d{1,6})$/.exec(clean)
  if (!m) return null
  return `${m[1]}-${m[2]!.padStart(6, '0')}`
}
