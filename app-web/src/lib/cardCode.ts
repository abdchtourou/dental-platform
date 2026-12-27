import { toLatinDigits } from './digits'

/** The visible number of a card (DMS-002400), not its secret code, which has 12 characters. */
export function isSerial(cleaned: string): boolean {
  return /^[A-Z]{2,4}-?\d{1,7}$/.test(cleaned)
}

/** A code as typed: Latin digits, capital letters, no spaces. */
export function cleanCode(typed: string): string {
  return toLatinDigits(typed).replace(/\s+/g, '').toUpperCase()
}
