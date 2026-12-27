import { describe, expect, it } from 'vitest'
import { cleanCode, parseCardQr } from '../cardCode'

describe('card codes', () => {
  it('reads the QR of a card and nothing else', () => {
    expect(parseCardQr(' v1:DMS-002400:AbC-9 ')).toEqual({ serial: 'DMS-002400', code: 'AbC-9' })
    for (const text of ['https://example.com', 'v2:DMS-1:X', 'v1:DMS-1', 'v1::X', 'v1:A:B:C', '']) {
      expect(parseCardQr(text)).toBeNull()
    }
  })

  it('accepts a code typed with Arabic digits, small letters and spaces', () => {
    expect(cleanCode(' dms-٠٠٢٤٠٠ ')).toBe('DMS-002400')
    expect(cleanCode('ab12 - cd34')).toBe('AB12-CD34')
  })
})
