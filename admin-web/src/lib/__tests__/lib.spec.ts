import { describe, expect, it } from 'vitest'
import { parseWholeNumber, toArabicDigits, toLatinDigits } from '../digits'
import {
  formatDateTime,
  formatMillions,
  formatMoney,
  formatNumber,
  formatPercent,
  formatRelative,
} from '../format'
import { canonicalSerial, cleanSerial, isValidSerial } from '../serial'

describe('digits', () => {
  it('converts Arabic-Indic and Persian digits to Latin', () => {
    expect(toLatinDigits('٢٤١٠')).toBe('2410')
    expect(toLatinDigits('۱۲۳')).toBe('123')
    expect(toLatinDigits('B-١٠٤٥')).toBe('B-1045')
  })

  it('converts Latin digits to Arabic-Indic', () => {
    expect(toArabicDigits(1045)).toBe('١٠٤٥')
  })

  it('parses whole numbers typed with either digit set and group separators', () => {
    expect(parseWholeNumber('٤٬٣٢٠٬٠٠٠')).toBe(4320000)
    expect(parseWholeNumber('4,320,000')).toBe(4320000)
    expect(parseWholeNumber(' 1 500 ')).toBe(1500)
    expect(parseWholeNumber('')).toBeNull()
    expect(parseWholeNumber('12a')).toBeNull()
    expect(parseWholeNumber('-5')).toBeNull()
    expect(parseWholeNumber('1.5')).toBeNull()
  })
})

describe('format', () => {
  it('uses Arabic-Indic digits like the Figma frames', () => {
    expect(formatNumber(2410)).toBe('٢٬٤١٠')
    expect(formatNumber(null)).toBe('—')
  })

  it('formats money in Syrian pounds', () => {
    expect(formatMoney(300000)).toBe('٣٠٠٬٠٠٠ ل.س')
  })

  it('formats millions with one decimal', () => {
    expect(formatMillions(31_100_000)).toBe('٣١٫١')
  })

  it('formats ratios as percentages', () => {
    expect(formatPercent(0.5)).toBe('٥٠٪؜')
  })

  it('shows API timestamps (UTC) in Damascus time', () => {
    // 13:57 UTC is 16:57 in Damascus (UTC+3).
    const text = formatDateTime('2026-11-27T13:57:26Z')
    expect(text).toContain('٤:٥٧')
    expect(text).toContain('٢٠٢٦')
  })

  it('formats relative times', () => {
    const now = new Date('2026-11-27T12:00:00Z')
    expect(formatRelative('2026-11-27T07:00:00Z', now)).toBe('قبل ٥ ساعات')
  })
})

describe('serial', () => {
  it('cleans what a scanner or a person typed', () => {
    expect(cleanSerial(' dm-٠٠٠١٢٣ ')).toBe('DM-000123')
  })

  it('accepts the PRD format, case-insensitive, dash optional', () => {
    expect(isValidSerial('DM-000123')).toBe(true)
    expect(isValidSerial('dm123')).toBe(true)
    expect(isValidSerial('DMS-2400')).toBe(true)
    expect(isValidSerial('D-1')).toBe(false)
    expect(isValidSerial('ABCDE-1')).toBe(false)
    expect(isValidSerial('DM-1234567')).toBe(false)
  })

  it('builds the canonical form', () => {
    expect(canonicalSerial('dm123')).toBe('DM-000123')
    expect(canonicalSerial('nope')).toBeNull()
  })
})
