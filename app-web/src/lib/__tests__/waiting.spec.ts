import { describe, expect, it } from 'vitest'
import { waitingLabel } from '../waiting'

describe('waitingLabel', () => {
  it('never shows a number below five', () => {
    expect(waitingLabel(0, 'course')).toBe('لا أحد ينتظر الآن')
    expect(waitingLabel(null, 'course')).toBe('مرضى بالانتظار: أقل من ٥')
    expect(waitingLabel(12, 'task')).toBe('بالانتظار: ١٢')
  })
})
