import { computed } from 'vue'
import { useMutation, useQuery } from '@tanstack/vue-query'
import { fetchWaitlist, joinWaitlist, type JoinWaitlist, type WaitTurn } from '@/api/patient'
import { useToastStore } from '@/stores/toast'
import { errorMessage } from '@/lib/errorMessage'
import { t } from '@/i18n'
import { useRefreshPatientBookings, WAITLIST_KEY } from './usePatientBookings'

/** The patient's turn in the waiting list. The team answers outside the site, so it is asked again. */
export function useWaitlist() {
  const query = useQuery({
    queryKey: WAITLIST_KEY,
    queryFn: fetchWaitlist,
    refetchInterval: ({ state }) =>
      state.data?.turn && state.data.turn.status !== 'lapsed' ? 60_000 : false,
  })
  const turn = computed(() => query.data.value?.turn ?? null)
  /** A turn that still stands: only one is allowed. */
  const standing = computed(() => (turn.value?.status === 'lapsed' ? null : turn.value))
  const consented = computed(() => query.data.value?.whatsapp_consent ?? false)
  return { query, turn, standing, consented }
}

/** Saves a turn. After a refusal too the lists are read again: something changed meanwhile. */
export function useJoinWaitlist(options: { onSaved?: () => void; toastErrors?: boolean } = {}) {
  const toast = useToastStore()
  const refresh = useRefreshPatientBookings()
  return useMutation({
    mutationFn: (body: JoinWaitlist) => joinWaitlist(body),
    onSuccess: ({ turn }) => {
      toast.success(t(turn?.status === 'offered' ? 'waitlist.savedOffered' : 'waitlist.saved'))
      options.onSaved?.()
    },
    onError: (e) => {
      if (options.toastErrors) toast.error(errorMessage(e))
    },
    onSettled: () => void refresh(),
  })
}

/** «معالجة لبية في حمص»: the treatment and where. */
export function turnTitle(turn: Pick<WaitTurn, 'treatment' | 'city'>) {
  return turn.city
    ? t('waitlist.inCity', { treatment: turn.treatment, city: turn.city })
    : turn.treatment
}
