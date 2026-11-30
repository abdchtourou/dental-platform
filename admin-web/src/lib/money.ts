/**
 * Money is a whole number of Syrian pounds (an integer, never a float): the API sends and accepts
 * integers, and the ledger is a sum of integers, so there is no rounding anywhere.
 *
 * Ledger sign convention (backend OfficeLedgerService): positive = the office owes us more,
 * negative = it owes less (a payment, or a reducing adjustment). Balance = SUM(amount);
 * a negative balance means WE owe the office (credit).
 */
import { toLatinDigits } from './digits'
import { formatMoney, formatNumber } from './format'

/** U+2212 MINUS SIGN, as in the frames' «− ١٣٨٬٧٨٠٬٠٠٠ ل.س». */
export const MINUS = '−'

/** Largest single payment or adjustment the API accepts (config/finance.php max_amount). */
export const MAX_AMOUNT = 100_000_000_000

/**
 * Parses an amount typed with Arabic-Indic, Persian or Latin digits and optional thousands separators
 * («١٢٬٥٠٠», «12,500», «12 500»). With `signed`, a leading -, −, – or + is accepted.
 * Returns null for empty or invalid text, decimals («12.5», «١٢٫٥») and unsafe integers.
 */
export function parseMoney(text: string, options: { signed?: boolean } = {}): number | null {
  let s = toLatinDigits(text)
    .trim()
    .replace(/[\s  ,٬'’]/g, '')
  let sign = 1
  if (options.signed && /^[-−–+]/.test(s)) {
    sign = s[0] === '+' ? 1 : -1
    s = s.slice(1)
  }
  if (!/^\d+$/.test(s)) return null
  const n = Number(s)
  if (!Number.isSafeInteger(n)) return null
  return sign * n
}

/** «١٢٬٥٠٠ ل.س» for positive amounts, «− ١٢٬٥٠٠ ل.س» for negative ones. */
export function formatSignedMoney(amount: number): string {
  if (amount < 0) return `${MINUS} ${formatMoney(-amount)}`
  return formatMoney(amount)
}

/** «+ ١٢٬٥٠٠ ل.س» / «− ١٢٬٥٠٠ ل.س»: always shows the sign (adjustment review). */
export function formatSignedMoneyExplicit(amount: number): string {
  return amount < 0 ? `${MINUS} ${formatMoney(-amount)}` : `+ ${formatMoney(amount)}`
}

/** How a ledger amount is shown: a reduction (payment, credit) uses the success color. */
export function ledgerTone(amount: number): 'reduces' | 'increases' {
  return amount < 0 ? 'reduces' : 'increases'
}

export type BalanceState = 'owed' | 'clear' | 'credit'

/** owed: the office owes us · clear: nothing due · credit: we owe the office. */
export function balanceState(balance: number): BalanceState {
  if (balance > 0) return 'owed'
  if (balance < 0) return 'credit'
  return 'clear'
}

/** Signed adjustment amount from the form: «increase» → +amount, «decrease» → −amount. */
export function signedAdjustment(direction: 'increase' | 'decrease', amount: number): number {
  return direction === 'increase' ? Math.abs(amount) : -Math.abs(amount)
}

/** Placeholder for the payment amount: the balance due, as in frames 37/39. */
export function amountPlaceholder(balance: number): string {
  return balance > 0 ? formatNumber(balance) : ''
}
