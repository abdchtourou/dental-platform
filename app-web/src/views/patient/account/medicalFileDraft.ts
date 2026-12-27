import type { Basics } from '@/lib/patientProfile'

export interface MedicalFileForm extends Basics {
  condition_ids: number[]
  other: string
  consent: boolean
}

/** What was typed before opening the privacy policy, for the way back. In memory only: it is health data. */
let draft: { patientId: number; form: MedicalFileForm } | null = null

export function keepDraft(patientId: number, form: MedicalFileForm) {
  draft = { patientId, form }
}
export function takeDraft(patientId: number | undefined): MedicalFileForm | null {
  const form = draft?.patientId === patientId ? draft?.form : null
  draft = null
  return form ?? null
}
