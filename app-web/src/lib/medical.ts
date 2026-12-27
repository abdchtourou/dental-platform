import type { Booking } from '@/api/student'

/** The student must read something about the patient's health before treating them. */
export function hasMedicalAlert({ patient }: Booking): boolean {
  return (
    !!patient && ((patient.medical_conditions?.length ?? 0) > 0 || !!patient.other_conditions_note)
  )
}
