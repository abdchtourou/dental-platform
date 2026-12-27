import { describe, expect, it } from 'vitest'
import type { PatientProfile } from '@/stores/session'
import {
  addToNote,
  basicsBody,
  basicsErrors,
  cityOptions,
  fileEntries,
  phoneError,
  withoutEntry,
} from '../patientProfile'

describe('patient file', () => {
  it('accepts an age in Arabic digits and refuses one out of range', () => {
    const form = { full_name: ' ليلى ', age: '٣٤', gender: 'female', city: 'دمشق' }
    expect(basicsErrors(form)).toEqual({})
    expect(basicsBody(form)).toEqual({ full_name: 'ليلى', age: 34, gender: 'female', city: 'دمشق' })
    for (const age of ['0', '121', 'x']) {
      expect(Object.keys(basicsErrors({ ...form, age }))).toEqual(['age'])
    }
  })

  it('refuses an incomplete phone number', () => {
    expect(phoneError('0944 812')).toBeTruthy()
    expect(phoneError('0944 812 09x')).toBeTruthy()
    expect(phoneError('٠٩٤٤ ٨١٢ ٠٩٣')).toBeNull()
    expect(phoneError('+963 944 812 093')).toBeNull()
  })

  it('keeps what the note already says when a condition is added', () => {
    const none = { other: '', remark: '' }
    expect(addToNote('ربو', { ...none, listed: 'السكري' })).toBe('ربو')
    expect(addToNote(null, { ...none, listed: 'السكري' })).toBeNull()
    expect(addToNote('ربو', { ...none, listed: 'السكري', remark: 'منذ سنة' })).toBe(
      'ربو\nالسكري: منذ سنة',
    )
    expect(addToNote(null, { listed: 'السكري', other: 'صرع', remark: 'خفيف' })).toBe('صرع: خفيف')
  })

  it('removes one entry of the file and keeps the others', () => {
    const patient = {
      conditions: [
        { id: 1, name: 'السكري' },
        { id: 2, name: 'الضغط' },
      ],
      other_conditions_note: 'السكري: منذ سنة\nصرع',
    } as PatientProfile
    const [sugar, , remark, other] = fileEntries(patient)
    expect(withoutEntry(patient, sugar!)).toEqual({
      condition_ids: [2],
      other_conditions_note: 'صرع',
    })
    expect(withoutEntry(patient, remark!)).toEqual({ other_conditions_note: 'صرع' })
    expect(withoutEntry(patient, other!)).toEqual({ other_conditions_note: 'السكري: منذ سنة' })
    // Already removed on another device: nothing else is lost.
    expect(withoutEntry(patient, { key: 'n9', text: 'ربو' })).toEqual({
      other_conditions_note: patient.other_conditions_note,
    })
  })

  it('keeps a city saved before the list existed', () => {
    expect(cityOptions('جبلة')[0]?.value).toBe('جبلة')
    expect(cityOptions('دمشق')).toHaveLength(14)
  })
})
