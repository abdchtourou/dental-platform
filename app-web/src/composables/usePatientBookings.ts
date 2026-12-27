import { computed } from 'vue'
import { useQuery, useQueryClient } from '@tanstack/vue-query'
import { fetchBookings } from '@/api/patient'

const KEY = ['patient', 'bookings']
export const WAITLIST_KEY = ['patient', 'waitlist']

/** The patient's bookings and what they allow. While a student's answer is awaited they are asked again. */
export function usePatientBookings() {
  const query = useQuery({
    queryKey: KEY,
    queryFn: fetchBookings,
    refetchInterval: ({ state }) =>
      state.data?.items.some((b) => b.status === 'pending') ? 60_000 : false,
  })
  const items = computed(() => query.data.value?.items ?? [])
  /** Only one booking can be open at a time. */
  const active = computed(() =>
    items.value.find((b) => b.status === 'pending' || b.status === 'accepted'),
  )
  const limit = computed(() => query.data.value?.cancellationLimit ?? 0)
  const cancellationsLeft = computed(() =>
    Math.max(0, limit.value - (query.data.value?.cancellations ?? 0)),
  )
  const blocked = computed(() => {
    const until = query.data.value?.blockedUntil
    return !!until && new Date(until).getTime() > Date.now()
  })
  return { query, items, active, limit, cancellationsLeft, blocked }
}

/** After a booking or a turn changed: both lists, and the seats of the tasks. */
export function useRefreshPatientBookings() {
  const queryClient = useQueryClient()
  return () =>
    Promise.all(
      [KEY, WAITLIST_KEY, ['patient', 'doctors'], ['patient', 'doctor']].map((queryKey) =>
        queryClient.invalidateQueries({ queryKey }),
      ),
    )
}
