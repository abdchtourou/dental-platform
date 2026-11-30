import { describe, expect, it } from 'vitest'
import {
  MINUS,
  amountPlaceholder,
  balanceState,
  formatSignedMoney,
  formatSignedMoneyExplicit,
  ledgerTone,
  parseMoney,
  signedAdjustment,
} from '../money'
import { arabicPlural, daysSince, formatNumericDate } from '../format'
import { i18n } from '@/i18n'

describe('parseMoney', () => {
  it('accepts Arabic-Indic, Persian and Latin digits', () => {
    expect(parseMoney('١٢٥٠٠')).toBe(12500)
    expect(parseMoney('۱۲۵۰۰')).toBe(12500)
    expect(parseMoney('12500')).toBe(12500)
  })

  it('accepts thousands separators and spaces', () => {
    expect(parseMoney('١٢٬٥٠٠')).toBe(12500)
    expect(parseMoney('12,500')).toBe(12500)
    expect(parseMoney(' 1 250 000 ')).toBe(1250000)
    expect(parseMoney('١٬٢٥٠٬٠٠٠')).toBe(1250000)
  })

  it('rejects decimals, letters and empty text (money is whole pounds)', () => {
    expect(parseMoney('12.5')).toBeNull()
    expect(parseMoney('١٢٫٥')).toBeNull()
    expect(parseMoney('12a')).toBeNull()
    expect(parseMoney('')).toBeNull()
    expect(parseMoney('   ')).toBeNull()
    expect(parseMoney('99999999999999999999')).toBeNull()
  })

  it('reads a sign only for signed amounts', () => {
    expect(parseMoney('-500')).toBeNull()
    expect(parseMoney('-500', { signed: true })).toBe(-500)
    expect(parseMoney('−٥٠٠', { signed: true })).toBe(-500)
    expect(parseMoney('–1,000', { signed: true })).toBe(-1000)
    expect(parseMoney('+250', { signed: true })).toBe(250)
    expect(parseMoney('--5', { signed: true })).toBeNull()
  })
})

describe('signed display', () => {
  it('shows negative amounts with the minus sign, positive ones without', () => {
    expect(formatSignedMoney(-138780000)).toBe(`${MINUS} ١٣٨٬٧٨٠٬٠٠٠ ل.س`)
    expect(formatSignedMoney(143100000)).toBe('١٤٣٬١٠٠٬٠٠٠ ل.س')
    expect(formatSignedMoney(0)).toBe('٠ ل.س')
  })

  it('always shows the sign in the adjustment review', () => {
    expect(formatSignedMoneyExplicit(50000)).toBe('+ ٥٠٬٠٠٠ ل.س')
    expect(formatSignedMoneyExplicit(-50000)).toBe(`${MINUS} ٥٠٬٠٠٠ ل.س`)
  })

  it('colors reductions (payments, credits) differently from increases', () => {
    expect(ledgerTone(-1)).toBe('reduces')
    expect(ledgerTone(1)).toBe('increases')
  })

  it('classifies a balance: owed, clear or credit (we owe the office)', () => {
    expect(balanceState(4320000)).toBe('owed')
    expect(balanceState(0)).toBe('clear')
    expect(balanceState(-50000)).toBe('credit')
  })

  it('turns the adjustment direction into a signed integer', () => {
    expect(signedAdjustment('increase', 5000)).toBe(5000)
    expect(signedAdjustment('decrease', 5000)).toBe(-5000)
    expect(signedAdjustment('decrease', -5000)).toBe(-5000)
  })

  it('uses the balance due as the payment placeholder', () => {
    expect(amountPlaceholder(8190000)).toBe('٨٬١٩٠٬٠٠٠')
    expect(amountPlaceholder(0)).toBe('')
    expect(amountPlaceholder(-10)).toBe('')
  })
})

describe('statement dates', () => {
  it('formats a numeric date in Damascus time (frames 37–40)', () => {
    // 22:30 UTC on Sep 26 is already Sep 27 in Damascus (UTC+3).
    expect(formatNumericDate('2026-09-26T22:30:00Z')).toBe('٢٠٢٦/٠٩/٢٧')
    expect(formatNumericDate(null)).toBe('—')
  })

  it('counts calendar days in Damascus', () => {
    const now = new Date('2026-11-29T10:00:00Z')
    expect(daysSince('2026-11-29T01:00:00Z', now)).toBe(0)
    expect(daysSince('2026-10-26T10:00:00Z', now)).toBe(34)
  })

  it('picks the Arabic plural form of «منذ N يوماً»', () => {
    const t = (n: number) =>
      i18n.global.t(`finance.days.${n === 0 ? 'zero' : arabicPlural(n)}`, { n: String(n) })
    expect(t(0)).toBe('اليوم')
    expect(t(1)).toBe('منذ يوم')
    expect(t(2)).toBe('منذ يومين')
    expect(t(5)).toBe('منذ 5 أيام')
    expect(t(34)).toBe('منذ 34 يوماً')
    expect(t(100)).toBe('منذ 100 يوم')
  })
})
