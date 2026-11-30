import { describe, expect, it } from 'vitest'
import { YEAR_CODE_PATTERN, yearOptions, yearPatch, type AcademicYear } from '../academicYears'

function year(over: Partial<AcademicYear>): AcademicYear {
  return {
    id: 1,
    code: 'y1',
    name_ar: 'سنة',
    sort_order: 1,
    is_active: true,
    courses_count: 0,
    students_count: 0,
    created_at: null,
    updated_at: null,
    ...over,
  }
}

const years = [
  year({ id: 1, code: 'a', name_ar: 'أ', sort_order: 1 }),
  year({ id: 2, code: 'b', name_ar: 'ب', sort_order: 2, is_active: false }),
  year({ id: 3, code: 'c', name_ar: 'ج', sort_order: 3 }),
]

describe('yearOptions', () => {
  it('offers the active years in API order, labelled with the Arabic name', () => {
    expect(yearOptions(years)).toEqual([
      { value: 'a', label: 'أ' },
      { value: 'c', label: 'ج' },
    ])
  })

  it("keeps an inactive year when it is the current value (an existing course's year)", () => {
    expect(yearOptions(years, 'b').map((o) => o.value)).toEqual(['a', 'b', 'c'])
  })
})

describe('yearPatch', () => {
  const y = year({ name_ar: 'السنة الثالثة', sort_order: 3, is_active: true })

  it('is empty when nothing changed (name trimmed)', () => {
    expect(yearPatch(y, { name_ar: ' السنة الثالثة ', sort_order: 3, is_active: true })).toEqual({})
  })

  it('sends only the changed fields', () => {
    expect(yearPatch(y, { name_ar: 'الثالثة', sort_order: 3, is_active: false })).toEqual({
      name_ar: 'الثالثة',
      is_active: false,
    })
    expect(yearPatch(y, { name_ar: 'السنة الثالثة', sort_order: 7, is_active: true })).toEqual({
      sort_order: 7,
    })
  })
})

describe('YEAR_CODE_PATTERN', () => {
  it("matches the API's rule: lowercase letters, digits, underscore", () => {
    for (const ok of ['3rd', '6th', 'intern_1']) expect(YEAR_CODE_PATTERN.test(ok)).toBe(true)
    for (const bad of ['3RD', 'third year', 'سنة', '3-rd', '']) {
      expect(YEAR_CODE_PATTERN.test(bad)).toBe(false)
    }
  })
})
