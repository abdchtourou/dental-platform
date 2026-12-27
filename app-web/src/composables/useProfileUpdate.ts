import { useRouter } from 'vue-router'
import { useMutation } from '@tanstack/vue-query'
import { updateProfile, type ProfileUpdate } from '@/api/patient'
import { useSessionStore, type PatientProfile } from '@/stores/session'
import { useToastStore } from '@/stores/toast'
import { profileWith } from '@/lib/patientProfile'

/**
 * Changes part of the patient's file, then returns to the account. The server replaces the whole file, so
 * the newest one is read first: another device may have changed it since this page was opened.
 */
export function useProfileUpdate(
  changes: (patient: PatientProfile) => Partial<ProfileUpdate>,
  done: string,
) {
  const router = useRouter()
  const session = useSessionStore()
  const toast = useToastStore()
  return useMutation({
    mutationFn: async () => {
      await session.fetchProfile()
      return updateProfile(profileWith(session.patient!, changes(session.patient!)))
    },
    onSuccess: async (profile) => {
      session.patient = profile
      toast.success(done)
      await router.replace({ name: 'patient-account' })
    },
  })
}
