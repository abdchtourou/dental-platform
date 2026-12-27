import { computed } from 'vue'
import type { PillTone } from '@/components/ui/AppPill.vue'
import { useStudentStatus } from './useStudentStatus'

/** The account check in one word, with its color. `missing`: no document was sent yet. */
export function useVerificationState() {
  const { eligibility, verification } = useStudentStatus()
  const state = computed<'verified' | 'rejected' | 'missing' | 'pending'>(() => {
    if (eligibility.value === 'verified') return 'verified'
    if (eligibility.value === 'rejected' && verification.data.value?.can_submit !== false) {
      return 'rejected'
    }
    return verification.data.value?.can_submit ? 'missing' : 'pending'
  })
  const tone = computed<PillTone>(
    () =>
      (({ verified: 'succ', rejected: 'err', missing: 'neu', pending: 'warn' }) as const)[
        state.value
      ],
  )
  return { state, tone, verification }
}
