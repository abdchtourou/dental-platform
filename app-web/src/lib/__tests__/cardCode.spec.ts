import { describe, expect, it } from 'vitest'
import { cleanCode, isSerial, parseCardQr } from '../cardCode'

describe('card codes', () => {
  it('reads the QR of a card and nothing else', () => {
    expect(parseCardQr(' v1:DMS-002400:AbC-9 ')).toEqual({ serial: 'DMS-002400', code: 'AbC-9' })
    for (const text of ['https://example.com', 'v2:DMS-1:X', 'v1:DMS-1', 'v1::X', 'v1:A:B:C', '']) {
      expect(parseCardQr(text)).toBeNull()
    }
  })

  it('tells the visible number of a card from its secret code', () => {
    for (const text of ['DMS-002400', 'DM000123', 'DM-1']) expect(isSerial(text)).toBe(true)
    for (const text of ['7K2F-9QMX-3RTA', 'ABCD-2345-6789', 'ABCD23456789', '']) {
      expect(isSerial(text)).toBe(false)
    }
  })

  it('accepts a code typed with Arabic digits, small letters and spaces', () => {
    expect(cleanCode(' dms-٠٠٢٤٠٠ ')).toBe('DMS-002400')
    expect(cleanCode('ab12 - cd34')).toBe('AB12-CD34')
  })
})
