import type { ProfileUpdate } from '@/api/patient'
import type { PatientProfile } from '@/stores/session'
import { t } from '@/i18n'
import { parseWholeNumber, toLatinDigits } from './digits'

/** The server keeps the city as free text; these are the 14 governorates. */
const CITIES = [
  'دمشق',
  'ريف دمشق',
  'حلب',
  'حمص',
  'حماة',
  'اللاذقية',
  'طرطوس',
  'إدلب',
  'درعا',
  'السويداء',
  'القنيطرة',
  'دير الزور',
  'الرقة',
  'الحسكة',
]

/** A city saved earlier that isn't in the list stays selectable. */
export function cityOptions(current?: string) {
  const all = current && !CITIES.includes(current) ? [current, ...CITIES] : CITIES
  return all.map((city) => ({ value: city, label: city }))
}

/** The fields the sign-up and the medical file share, as the person types them. */
export interface Basics {
  full_name: string
  age: string
  gender: string | undefined
  city: string | undefined
}

const MAX_AGE = 120

export function basicsErrors(form: Basics): Record<string, string> {
  const out: Record<string, string> = {}
  if (!form.full_name.trim()) out.full_name = t('patientFile.errors.name')
  const age = parseWholeNumber(form.age)
  if (!form.age.trim()) out.age = t('patientFile.errors.age')
  else if (age === null || age < 1 || age > MAX_AGE) out.age = t('patientFile.errors.ageRange')
  if (!form.gender) out.gender = t('patientFile.errors.gender')
  if (!form.city) out.city = t('patientFile.errors.city')
  return out
}

/** Call after `basicsErrors` found nothing. */
export function basicsBody(form: Basics) {
  return {
    full_name: form.full_name.trim(),
    age: parseWholeNumber(form.age)!,
    gender: form.gender as 'male' | 'female',
    city: form.city!,
  }
}

const MIN_PHONE_DIGITS = 10

export function phoneError(phone: string): string | null {
  if (!phone.trim()) return t('patientFile.errors.phone')
  const latin = toLatinDigits(phone.trim())
  const complete =
    /^\+?[\d\s()-]+$/.test(latin) && latin.replace(/\D/g, '').length >= MIN_PHONE_DIGITS
  return complete ? null : t('patientFile.errors.phoneIncomplete')
}

/** The saved file with some fields changed: the server only takes the whole of it. */
export function profileWith(
  patient: PatientProfile,
  changes: Partial<ProfileUpdate>,
): ProfileUpdate {
  return {
    full_name: patient.full_name,
    age: patient.age,
    gender: patient.gender as ProfileUpdate['gender'],
    phone: patient.phone,
    city: patient.city,
    condition_ids: patient.conditions.map((c) => c.id),
    other_conditions_note: patient.other_conditions_note,
    ...changes,
  }
}

export const NOTE_MAX = 1000

/**
 * The server keeps one text for everything that isn't in its list of conditions. A new condition, or a
 * remark on a listed one, is added to it as a new line.
 */
export function addToNote(
  note: string | null,
  added: { listed?: string; other: string; remark: string },
): string | null {
  const other = added.other.trim()
  const remark = added.remark.trim()
  const subject = other || (remark ? added.listed : '')
  const line = [subject, remark].filter(Boolean).join(': ')
  return [note, line].filter(Boolean).join('\n') || null
}

/** One row of the medical file: a condition from the server's list, or a line of the free text. */
export interface FileEntry {
  key: string
  text: string
  conditionId?: number
}

const noteLines = (note: string | null) =>
  (note ?? '')
    .split('\n')
    .map((line) => line.trim())
    .filter(Boolean)

export function fileEntries(patient: PatientProfile): FileEntry[] {
  return [
    ...patient.conditions.map((c) => ({ key: `c${c.id}`, text: c.name, conditionId: c.id })),
    ...noteLines(patient.other_conditions_note).map((text, i) => ({ key: `n${i}`, text })),
  ]
}

/** The file without one entry. A remark on a listed condition («السكري: …») goes away with it. */
export function withoutEntry(patient: PatientProfile, entry: FileEntry): Partial<ProfileUpdate> {
  const lines = noteLines(patient.other_conditions_note)
  if (entry.conditionId === undefined) {
    const at = lines.indexOf(entry.text)
    return { other_conditions_note: lines.filter((_, i) => i !== at).join('\n') || null }
  }
  return {
    condition_ids: patient.conditions.map((c) => c.id).filter((id) => id !== entry.conditionId),
    other_conditions_note:
      lines.filter((line) => !line.startsWith(`${entry.text}: `)).join('\n') || null,
  }
}
