import { describe, expect, it } from 'vitest'
import { activationQrText, parseCardFile } from '../cardFile'

const HEADER = 'serial,activation_code,backup_code'
const LINE = 'DM-000001,7KQ4ZP2M9XH3TR8WCN5BVJ6Y,ABCD-EFGH-JKLM'

describe('card file', () => {
  it('reads the cards of an exported file', () => {
    const cards = parseCardFile(`${HEADER}\n${LINE}\n`)
    expect(cards).toEqual([
      {
        serial: 'DM-000001',
        activationCode: '7KQ4ZP2M9XH3TR8WCN5BVJ6Y',
        backupCode: 'ABCD-EFGH-JKLM',
      },
    ])
    expect(activationQrText(cards![0]!)).toBe('v1:DM-000001:7KQ4ZP2M9XH3TR8WCN5BVJ6Y')
  })

  it('reads a file saved again by Excel (BOM, Windows line ends)', () => {
    expect(parseCardFile(`\uFEFF${HEADER}\r\n${LINE}\r\n${LINE}\r\n`)).toHaveLength(2)
  })

  it('refuses other files and damaged lines', () => {
    for (const text of [
      '',
      HEADER,
      'name,phone\na,b',
      `${HEADER}\nDM-000001,ABC`,
      `${HEADER}\nx,y,z`,
    ])
      expect(parseCardFile(text)).toBeNull()
  })
})
