import { describe, expect, it } from 'vitest'
import { termPatch, type Term } from '../terms'

const term: Term = {
  id: 1,
  name_ar: 'الفصل الأول',
  starts_on: '2026-12-01',
  ends_on: '2027-04-30',
  state: 'current',
  free_courses_count: 3,
  created_at: null,
  updated_at: null,
}

describe('termPatch', () => {
  it('sends only what changed', () => {
    const same = { name_ar: term.name_ar, starts_on: term.starts_on, ends_on: term.ends_on }
    expect(termPatch(term, same)).toEqual({})
    expect(termPatch(term, { ...same, ends_on: '2027-05-10' })).toEqual({ ends_on: '2027-05-10' })
  })
})
