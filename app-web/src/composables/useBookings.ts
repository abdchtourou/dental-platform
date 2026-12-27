import { useQuery, useQueryClient } from '@tanstack/vue-query'
import { fetchBookings, type BookingStatus } from '@/api/student'
import { useStudentStatus } from './useStudentStatus'

const BOOKINGS_KEY = ['student', 'bookings']

/** Bookings in one status. New requests come from patients at any time, so pending ones are asked again. */
export function useBookings(status: BookingStatus) {
  const { opened } = useStudentStatus()
  return useQuery({
    queryKey: [...BOOKINGS_KEY, status],
    queryFn: () => fetchBookings(status),
    enabled: opened,
    refetchInterval: status === 'pending' ? 60_000 : false,
  })
}

/** After a booking changed: its lists, and the seats of its task. */
export function useRefreshBookings() {
  const queryClient = useQueryClient()
  return () =>
    Promise.all([
      queryClient.invalidateQueries({ queryKey: BOOKINGS_KEY }),
      queryClient.invalidateQueries({ queryKey: ['student', 'subscriptions'] }),
      queryClient.invalidateQueries({ queryKey: ['student', 'subscription'] }),
    ])
}
